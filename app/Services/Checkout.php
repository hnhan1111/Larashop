<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Sku;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Checkout
{
    private const BANK_HOLD_HOURS = 24;

    public function __construct(private Cart $cart) {}

    public function bankAccount(): ?array
    {
        $account = array_map(fn ($value) => trim((string) $value), config('shop.bank_transfer'));

        $mode = config('shop.sepay.mode');
        if ($mode !== 'disabled') {
            $enabled = match ($mode) {
                'simulation' => app()->environment('local', 'testing'),
                'live' => config('shop.sepay.verified') === true,
                default => false,
            };
            if (! $enabled || ! filled(config('shop.sepay.gateway'))
                || strlen((string) config('shop.sepay.secret')) < 32) {
                return null;
            }
            $account['mode'] = $mode;
            $account['gateway'] = config('shop.sepay.gateway');
        }

        return $account['bank'] !== '' && $account['holder'] !== '' && ctype_digit($account['account']) ? $account : null;
    }

    public function place(User $user, array $data): Order
    {
        return DB::transaction(function () use ($user, $data) {
            $user = User::lockForUpdate()->findOrFail($user->id);
            abort_unless($user->active && $user->role === 'customer', 403);
            $intent = $data['checkout_token'];
            if ($existing = Order::where('user_id', $user->id)->where('intent', $intent)->first()) {
                return $existing;
            }
            if ($data['method'] === 'vnpay' && ! app(Vnpay::class)->ready()) {
                $this->error('VNPay chưa được cấu hình. Vui lòng chọn phương thức khác.');
            }
            $bankAccount = $data['method'] === 'bank' ? $this->bankAccount() : null;
            if ($data['method'] === 'bank' && ! $bankAccount) {
                $this->error('Cửa hàng chưa cấu hình tài khoản nhận chuyển khoản. Vui lòng chọn phương thức khác.');
            }
            $quote = $this->cart->quote($user->cart ?? [], true);
            if (! $quote['valid']) {
                $this->error('Giỏ hàng trống hoặc tồn kho đã thay đổi.');
            }
            if ($quote['failedVoucher']) {
                $this->error('Voucher không còn hợp lệ. Hãy cập nhật giỏ hàng.');
            }
            if ($data['method'] === 'vnpay' && ($quote['total'] < 5000 || $quote['total'] >= 1000000000)) {
                $this->error('Số tiền nằm ngoài phạm vi hỗ trợ của VNPay. Vui lòng chọn phương thức khác.');
            }
            if ($bankAccount && $quote['total'] === 0) {
                $this->error('Đơn hàng có tổng tiền 0 ₫. Vui lòng chọn COD để đặt hàng.');
            }
            $voucher = $quote['voucher'];
            $order = Order::create([
                ...collect($data)->only(['name', 'phone', 'address', 'note', 'method'])->all(),
                ...collect($quote)->only(['subtotal', 'discount', 'shipping', 'total'])->all(),
                'user_id' => $user->id, 'intent' => $intent, 'code' => 'LS'.strtoupper(Str::random(14)),
                'email' => $user->email, 'voucher_id' => $voucher?->id, 'voucher_code' => $voucher?->code,
                'status' => 'pending', 'payment_status' => 'pending',
                'bank_transfer' => $bankAccount,
                'expires_at' => match ($data['method']) {
                    'vnpay' => now()->addMinutes(15),
                    'bank' => now()->addHours(self::BANK_HOLD_HOURS),
                    default => null,
                },
            ]);
            $runningSubtotal = 0;
            $allocatedDiscount = 0;
            foreach ($quote['lines'] as $index => $line) {
                ['sku' => $sku,'quantity' => $quantity,'amount' => $amount] = $line;
                $runningSubtotal += $amount;
                $discountThroughLine = $index === count($quote['lines']) - 1
                    ? $quote['discount']
                    : (int) floor($quote['discount'] * ($runningSubtotal / $quote['subtotal']));
                $discount = $discountThroughLine - $allocatedDiscount;
                $allocatedDiscount = $discountThroughLine;
                $order->items()->create([
                    'sku_id' => $sku->id, 'sku' => $sku->sku, 'name' => $sku->product->name, 'options' => $sku->options,
                    'quantity' => $quantity, 'price' => $sku->price, 'original_price' => $sku->original_price, 'discount' => $discount,
                ]);
                $sku->decrement('stock', $quantity);
            }
            $voucher?->increment('used');
            $user->forceFill(['cart' => []])->save();

            return $order;
        }, 3);
    }

    public function useBankTransfer(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            if ($order->bank_transfer && $order->awaitingPayment() && $order->expires_at?->isFuture()) {
                return;
            }
            $account = $this->bankAccount();
            if (! $account || $order->method !== 'vnpay' || ! $order->awaitingPayment() || ! $order->expires_at?->isFuture()) {
                $this->error('Đơn này hiện không thể chuyển sang thanh toán qua tài khoản ngân hàng.');
            }
            $order->update(['bank_transfer' => $account, 'expires_at' => now()->addHours(self::BANK_HOLD_HOURS)]);
        }, 3);
    }

    public function release(Order $order, string $paymentStatus): void
    {
        if ($order->released_at) {
            return;
        }
        foreach ($order->items()->orderBy('sku_id')->get() as $item) {
            Sku::whereKey($item->sku_id)->increment('stock', $item->quantity);
        }
        if ($order->voucher_id) {
            Voucher::whereKey($order->voucher_id)->where('used', '>', 0)->decrement('used');
        }
        $order->update(['released_at' => now(), 'status' => 'cancelled', 'payment_status' => $paymentStatus]);
    }

    public function expire(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            $this->releaseIfExpired($order);
        }, 3);
    }

    /** Gọi trong transaction với đơn đã được khóa. */
    public function releaseIfExpired(Order $order): void
    {
        if ($order->awaitingPayment() && $order->expires_at?->lte(now())) {
            $this->release($order, 'expired');
        }
    }

    private function error(string $message): never
    {
        throw ValidationException::withMessages(['checkout' => $message]);
    }
}
