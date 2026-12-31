<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Đối soát thanh toán: tính số tiền thực nhận của đơn và xử lý khi khách trả thừa hoặc thiếu.
 * Mọi hàm ghi dữ liệu phải được gọi trong transaction với đơn đã lockForUpdate.
 */
class Reconciliation
{
    /** Các kết quả giao dịch làm tăng số tiền thực nhận. */
    public const CREDIT = ['paid', 'underpaid', 'overpaid', 'duplicate_success', 'late', 'manual', 'bank_received'];

    public const RESULTS = [
        'paid' => 'Đã thu', 'underpaid' => 'Thanh toán thiếu', 'overpaid' => 'Thanh toán thừa',
        'late' => 'Đến muộn · cần đối soát', 'duplicate_success' => 'Thanh toán trùng · cần hoàn tiền',
        'reversed' => 'Đã đảo ghép (không cộng)', 'manual' => 'Đã ghi nhận thu tiền', 'bank_received' => 'Đã nhận chuyển khoản', 'refund' => 'Đã hoàn tiền cho khách',
        'waived' => 'Miễn phần thiếu', 'failed' => 'Thất bại',
    ];

    /** @return array{received:int,refunded:int,waived:int,net:int,covered:int} */
    public function totals(Order $order): array
    {
        // Under REPEATABLE READ a prior lookup may have established an old snapshot.
        // Read the latest committed entries after locking the order, including our own writes.
        $entries = $order->payments()->orderBy('id');
        if (DB::transactionLevel() > 0) {
            $entries->lockForUpdate();
        }
        $rows = $entries->get(['result', 'amount']);
        $sum = fn (array $results): int => (int) $rows->whereIn('result', $results)->sum('amount');
        $received = $sum(self::CREDIT);
        $refunded = $sum(['refund']);
        $waived = $sum(['waived']);
        $net = $received - $refunded;

        return ['received' => $received, 'refunded' => $refunded, 'waived' => $waived, 'net' => $net, 'covered' => $net + $waived];
    }

    /** Số tiền khách còn thiếu (đã tính phần được miễn). */
    public function shortfall(Order $order): int
    {
        return max(0, $order->total - $this->totals($order)['covered']);
    }

    /** Số tiền cần hoàn: phần thừa với đơn đang xử lý, hoặc toàn bộ tiền đã nhận với đơn đã hủy/hết hạn. */
    public function refundable(Order $order): int
    {
        $t = $this->totals($order);
        if ($order->released_at) {
            return max(0, $t['net']);
        }

        return max(0, min($t['net'], $t['covered'] - $order->total));
    }

    /** Tính lại trạng thái thanh toán từ sổ giao dịch. */
    public function refresh(Order $order): void
    {
        $t = $this->totals($order);
        $changes = ['paid_amount' => max(0, $t['net'])];
        if ($order->released_at) {
            if ($t['net'] > 0) {
                $changes['payment_status'] = 'review';
            } elseif ($t['refunded'] > 0) {
                $changes['payment_status'] = 'refunded';
            }
        } elseif ($t['covered'] > $order->total) {
            $changes['payment_status'] = 'overpaid';
            $changes['paid_at'] = $order->paid_at ?? now();
        } elseif ($t['covered'] === $order->total) {
            $changes['payment_status'] = 'paid';
            $changes['paid_at'] = $order->paid_at ?? now();
        } elseif ($t['covered'] > 0) {
            $changes['payment_status'] = 'partial';
        } else {
            $changes['payment_status'] = 'pending';
        }
        if (! $order->released_at && $t['covered'] < $order->total) {
            $changes['paid_at'] = null;
        }
        $order->update($changes);
    }

    /** Ghi nhận khoản thu thực tế (COD, chuyển khoản bổ sung...). */
    public function receive(Order $order, int $amount, string $note, ?User $admin = null): void
    {
        if ($order->released_at || $order->status === 'cancelled') {
            $this->fail('Đơn đã hủy hoặc hết hạn, không thể ghi nhận thu tiền. Hãy hoàn tiền nếu đã nhận.');
        }
        if ($order->bank_transfer || ! in_array($order->payment_status, ['pending', 'partial'], true) || ($order->payment_status === 'pending' && $order->method !== 'cod')) {
            $this->fail('Đơn này không ở trạng thái cho phép ghi nhận thu tiền.');
        }
        $this->entry($order, 'manual', $amount, $note, $admin);
        $this->refresh($order);
    }

    public function receiveBank(Order $order, int $amount, string $reference, ?string $note, User $admin): void
    {
        if (config('shop.sepay.mode') !== 'disabled') {
            $this->fail('Hãy đối soát trong danh sách giao dịch ngân hàng để tránh ghi nhận hai lần.');
        }
        if (! $order->bank_transfer || isset($order->bank_transfer['mode'])) {
            $this->fail('Đơn chưa chọn thanh toán qua tài khoản ngân hàng.');
        }

        $key = hash('sha256', 'bank:'.$order->bank_transfer['account'].':'.strtoupper($reference));
        try {
            $order->payments()->create([
                'event_key' => $key,
                'amount' => $amount,
                'result' => $order->released_at ? 'late' : 'bank_received',
                'note' => $note,
                'admin_id' => $admin->id,
                'payload' => ['bank_reference' => $reference],
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['reference' => 'Mã giao dịch này đã được ghi nhận cho tài khoản nhận tiền.']);
        }
        $this->refresh($order);
    }

    public function reviewVnpayAmount(Order $order, int $paymentId, string $note, User $admin): void
    {
        $payment = $order->unreviewedVnpayPayments()->find($paymentId);
        if (! $payment) {
            $this->fail('Giao dịch không thuộc đơn này hoặc đã được đối soát.');
        }
        $payment->update(['amount_reviewed_at' => now(), 'admin_id' => $admin->id, 'note' => $note]);
    }

    /** Chấp nhận phần thiếu nhỏ để đóng đơn (có giới hạn bởi shop.max_waive). */
    public function waive(Order $order, string $note, ?User $admin = null): void
    {
        $short = $this->shortfall($order);
        if ($order->expires_at?->isPast() || $order->payment_status !== 'partial' || $short <= 0) {
            $this->fail('Chỉ miễn được phần thiếu của đơn đang ở trạng thái thanh toán thiếu.');
        }
        $limit = (int) config('shop.max_waive');
        if ($short > $limit) {
            $this->fail('Phần thiếu '.number_format($short, 0, ',', '.').' ₫ vượt mức được miễn tối đa '.number_format($limit, 0, ',', '.').' ₫. Hãy thu thêm hoặc hủy đơn và hoàn tiền.');
        }
        $this->entry($order, 'waived', $short, $note, $admin);
        $this->refresh($order);
    }

    /** Ghi nhận đã hoàn tiền ngoài hệ thống (chuyển khoản/VNPay merchant portal). */
    public function refund(Order $order, string $note, ?User $admin = null, ?int $approved = null): int
    {
        $amount = $approved ?? $this->refundable($order);
        if ($amount <= 0 || $amount > $this->refundable($order)) {
            $this->fail('Đơn không có khoản tiền nào cần hoàn.');
        }
        $this->entry($order, 'refund', $amount, $note, $admin);
        $this->refresh($order);

        return $amount;
    }

    private function entry(Order $order, string $result, int $amount, string $note, ?User $admin): Payment
    {
        return $order->payments()->create([
            'event_key' => hash('sha256', $result.':'.$order->id.':'.Str::uuid()),
            'transaction_no' => null, 'result' => $result, 'amount' => $amount,
            'note' => Str::limit($note, 500, ''), 'admin_id' => $admin?->id, 'payload' => [],
        ]);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['action' => $message]);
    }
}
