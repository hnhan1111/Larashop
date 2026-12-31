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
        if ($mode === 'disabled') {
            return null;
        }
        if ($mode !== 'disabled') {
            $enabled = match ($mode) {
                'simulation' => app()->environment('local', 'testing') && $account['account'] === '000123' && $account['bank'] === 'DemoBank' && $account['holder'] === 'SIMULATION' && config('shop.sepay.gateway') === 'DemoBank',
                'live' => config('shop.sepay.verified') === true && $account['bank'] !== 'DemoBank' && $account['account'] !== '000123',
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
            if (! in_array($data['method'], ['cod', 'bank'], true)) {
                $this->error('Phương thức không được hỗ trợ.');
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
                    : (int) bcdiv(bcmul((string) $quote['discount'], (string) $runningSubtotal, 0), (string) $quote['subtotal'], 0);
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

    public function release(Order $order, string $paymentStatus): void
    {
        if ($order->released_at) {
            return;
        }
        $before = Finance::snapshot($order);
        foreach ($order->items()->orderBy('sku_id')->get() as $item) {
            Sku::whereKey($item->sku_id)->increment('stock', $item->quantity);
        }
        if ($order->voucher_id) {
            Voucher::whereKey($order->voucher_id)->where('used', '>', 0)->decrement('used');
        }
        $order->update(['released_at' => now(), 'status' => 'cancelled', 'payment_status' => $paymentStatus]);
        if ($paymentStatus === 'expired') {
            app(Reconciliation::class)->refresh($order);
            Finance::log($order, null, 'expire', $before, 'Hết thời hạn giữ hàng');
        }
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
