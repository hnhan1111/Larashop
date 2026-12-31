<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'paid_at' => 'datetime', 'released_at' => 'datetime', 'bank_transfer' => 'array'];
    }

    public const STATES = ['pending' => 'Chờ duyệt', 'processing' => 'Đang xử lý', 'shipping' => 'Đang giao', 'completed' => 'Hoàn thành', 'cancelled' => 'Đã hủy'];

    public const PAYMENT = ['pending' => 'Chờ thanh toán', 'paid' => 'Đã thanh toán', 'failed' => 'Thất bại', 'expired' => 'Hết hạn', 'review' => 'Cần đối soát', 'partial' => 'Thanh toán thiếu', 'overpaid' => 'Thanh toán thừa', 'refunded' => 'Đã hoàn tiền'];

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Số tiền khách còn thiếu (>0) hoặc đã trả thừa (<0) so với tổng đơn. */
    public function balance(): int
    {
        return (int) $this->total - (int) $this->paid_amount;
    }

    public function paymentMethodLabel(): string
    {
        return $this->bank_transfer ? 'Chuyển khoản ngân hàng' : strtoupper($this->method);
    }

    public function settled(): bool
    {
        return in_array($this->payment_status, ['paid', 'overpaid'], true);
    }

    public function canAdvancePaymentTo(string $status): bool
    {
        return ($this->settled() && ($this->method !== 'vnpay' || ! $this->unreviewedVnpayPayments()->exists())) || ($this->method === 'cod'
            && ($status === 'processing' || ($status === 'shipping' && $this->payment_status === 'pending')));
    }

    public function unreviewedVnpayPayments()
    {
        return $this->payments()->whereNotNull('vnpay_transaction_no')
            ->where('amount', '!=', $this->total)->whereNull('amount_reviewed_at');
    }

    /** Dấu phiên bản cho giao diện, không đưa thông tin ngân hàng vào phản hồi. */
    public function trackingVersion(): string
    {
        return hash('sha256', json_encode([
            $this->status, $this->payment_status, $this->paid_amount, $this->expires_at?->timestamp,
            (bool) $this->bank_transfer, $this->payments()->count(),
            $this->method === 'vnpay' && $this->unreviewedVnpayPayments()->exists(),
        ], JSON_THROW_ON_ERROR));
    }

    public function awaitingPayment(): bool
    {
        return in_array($this->payment_status,['pending','partial'],true) && $this->status !== 'cancelled' && ! $this->released_at;
    }

    public function canCancelPaid(): bool
    {
        return $this->settled() && ! $this->released_at && $this->paid_amount > 0
            && in_array('cancelled', $this->nextStatuses(), true);
    }

    public function nextStatuses(): array
    {
        return match ($this->status) {
            'pending' => ['processing', 'cancelled'],'processing' => ['shipping', 'cancelled'],'shipping' => ['completed'],default => []
        };
    }
}
