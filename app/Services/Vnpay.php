<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class Vnpay
{
    public function ready(): bool
    {
        return filled(config('shop.vnpay.terminal')) && filled(config('shop.vnpay.secret'));
    }

    private function encode(array $fields): string
    {
        ksort($fields, SORT_STRING);

        return http_build_query($fields, '', '&', PHP_QUERY_RFC1738);
    }

    public function sign(array $fields): string
    {
        return hash_hmac('sha512', $this->encode($fields), (string) config('shop.vnpay.secret'));
    }

    public function fields(array $query): array
    {
        return array_filter($query, fn ($key) => str_starts_with($key, 'vnp_') && ! in_array($key, ['vnp_SecureHash', 'vnp_SecureHashType'], true), ARRAY_FILTER_USE_KEY);
    }

    public function valid(array $query): bool
    {
        if (! $this->ready() || ($query['vnp_TmnCode'] ?? '') !== config('shop.vnpay.terminal') || ! is_string($query['vnp_SecureHash'] ?? null)) {
            return false;
        }
        foreach ($this->fields($query) as $value) {
            if (! is_string($value)) {
                return false;
            }
        }

        return hash_equals($this->sign($this->fields($query)), $query['vnp_SecureHash']);
    }

    public function redirectUrl(Order $order, string $ip): string
    {
        $fields = [
            'vnp_Version' => '2.1.0', 'vnp_Command' => 'pay', 'vnp_TmnCode' => config('shop.vnpay.terminal'),
            'vnp_Amount' => $order->total * 100, 'vnp_CurrCode' => 'VND', 'vnp_TxnRef' => $order->code,
            'vnp_OrderInfo' => 'Thanh toan don '.$order->code, 'vnp_OrderType' => 'other', 'vnp_Locale' => 'vn',
            'vnp_ReturnUrl' => config('shop.vnpay.return_url') ?: route('vnpay.return'), 'vnp_IpAddr' => $ip,
            'vnp_CreateDate' => $order->created_at->format('YmdHis'), 'vnp_ExpireDate' => $order->expires_at->format('YmdHis'),
        ];

        return config('shop.vnpay.url').'?'.$this->encode($fields).'&vnp_SecureHash='.$this->sign($fields);
    }

    public function amountMatches(Order $order, array $query): bool
    {
        $amount = $query['vnp_Amount'] ?? '';

        return is_string($amount) && ctype_digit($amount)
            && (ltrim($amount, '0') ?: '0') === (string) ($order->total * 100);
    }

    /** Số tiền VND thực nhận theo VNPay (vnp_Amount/100), hoặc null nếu dữ liệu không hợp lệ. */
    public function receivedAmount(array $query): ?int
    {
        $amount = $query['vnp_Amount'] ?? '';
        if (! is_string($amount) || ! ctype_digit($amount) || strlen($amount) > 15) {
            return null;
        }
        $value = (int) $amount;

        return $value > 0 && $value % 100 === 0 ? intdiv($value, 100) : null;
    }

    public function ipn(array $query, Checkout $checkout): array
    {
        $reply = fn ($code, $message) => ['RspCode' => $code, 'Message' => $message];
        if (! $this->valid($query)) {
            return $reply('97', 'Invalid signature');
        }
        try {
            return DB::transaction(function () use ($query, $checkout, $reply) {
                // SQLite bỏ qua FOR UPDATE. Lấy khóa ghi trước lần đọc đầu tiên
                // để hai IPN không cùng nâng khóa đọc lên khóa ghi.
                if (DB::connection()->getDriverName() === 'sqlite') {
                    DB::statement('UPDATE orders SET id = id WHERE 0');
                }
                $order = Order::where('code', $query['vnp_TxnRef'] ?? '')->where('method', 'vnpay')->lockForUpdate()->first();
                if (! $order) {
                    return $reply('01', 'Order not found');
                }
                $status = $query['vnp_TransactionStatus'] ?? '';
                $response = $query['vnp_ResponseCode'] ?? '';
                // Chỉ trạng thái kết thúc mới được ghi sổ hoặc giải phóng hàng.
                if (! in_array($status, ['00', '02'], true)
                    || ! preg_match('/^\d{2}$/D', $response)
                    || ($status === '00' && $response !== '00')) {
                    return $reply('99', 'Unconfirmed transaction status');
                }
                $success = $status === '00';
                $matches = $this->amountMatches($order, $query);
                $actual = $matches ? $order->total : $this->receivedAmount($query);
                // Giao dịch lỗi hoặc số tiền không đọc được: không có tiền để ghi nhận.
                if (! $matches && (! $success || $actual === null)) {
                    return $reply('04', 'Invalid amount');
                }
                $number = $query['vnp_TransactionNo'] ?? '';
                if ($success && (! ctype_digit($number) || ! ltrim($number, '0') || strlen($number) > 32)) {
                    return $reply('99', 'Invalid transaction number');
                }
                $number = ltrim($number, '0');
                $event = hash('sha256', $success ? 'success:'.$number : $this->encode($this->fields($query)));
                if (Payment::where('event_key', $event)->exists()
                    || ($success && Payment::where('vnpay_transaction_no', $number)->exists())) {
                    return $reply('02', 'Order already confirmed');
                }
                $wasPaid = $order->settled();
                if ($wasPaid && ! $success) {
                    return $reply('02', 'Order already confirmed');
                }
                $checkout->releaseIfExpired($order);
                $result = match (true) {
                    ! $success => 'failed',
                    (bool) $order->released_at => 'late',
                    $wasPaid => 'duplicate_success',
                    $actual < $order->total => 'underpaid',
                    $actual > $order->total => 'overpaid',
                    default => 'paid',
                };
                // Tiền thật chỉ có khi giao dịch thành công; giao dịch lỗi ghi theo tổng đơn như trước.
                $order->payments()->create([
                    'event_key' => $event,
                    'transaction_no' => $success ? $number : null,
                    'vnpay_transaction_no' => $success ? $number : null,
                    'amount' => $success ? $actual : $order->total,
                    'result' => $result,
                    'payload' => array_intersect_key($query, array_flip([
                        'vnp_Amount', 'vnp_BankCode', 'vnp_PayDate', 'vnp_ResponseCode', 'vnp_TransactionStatus', 'vnp_TxnRef',
                    ])),
                ]);
                if ($success) {
                    app(Reconciliation::class)->refresh($order);
                } elseif (! $order->bank_transfer && $order->awaitingPayment()) {
                    $checkout->release($order, 'failed');
                }
                if ($wasPaid) {
                    return $reply('02', 'Order already confirmed');
                }

                return $success && ! $matches
                    ? $reply('04', 'Invalid amount - recorded for reconciliation')
                    : $reply('00', 'Confirm Success');
            }, 3);
        } catch (UniqueConstraintViolationException) {
            return $reply('02', 'Transaction already confirmed');
        }
    }
}
