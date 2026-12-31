<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BankWebhook
{
    public function __construct(private Checkout $checkout, private Reconciliation $ledger) {}

    private function mode(): ?string
    {
        $mode = config('shop.sepay.mode');

        return $mode !== 'disabled' && $this->checkout->bankAccount() ? $mode : null;
    }

    public function qrUrl(Order $order): ?string
    {
        $bank = $order->bank_transfer;
        if (! $this->mode() || ! $bank || $bank !== $this->checkout->bankAccount()
            || ! $order->awaitingPayment() || ! $order->expires_at?->isFuture()) {
            return null;
        }
        $due = $this->ledger->shortfall($order);
        if ($due <= 0) {
            return null;
        }

        if ($this->mode() === 'simulation') {
            return 'SIMULATION|DemoBank|000123|'.$due.'|'.$order->code;
        }

        return 'https://qr.sepay.vn/img?'.http_build_query([
            'acc' => $bank['account'], 'bank' => $bank['bank'], 'amount' => $due, 'des' => $order->code,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    private function destination(string $gateway, string $account): string
    {
        return hash_hmac('sha256', strtolower($gateway).':'.$account, config('app.key'));
    }

    public function handle(Request $request): void
    {
        $mode = $this->mode();
        abort_unless($mode && ($mode !== 'live' || $request->isSecure()), 503);
        $body = $request->getContent();
        abort_unless($request->isJson() && strlen($body) <= 32768, 400);
        $timestamp = $request->header('X-SePay-Timestamp', '');
        $expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, config('shop.sepay.secret'));
        abort_unless(preg_match('/^\d{10}$/D', $timestamp) && abs(time() - (int) $timestamp) <= 300
            && hash_equals($expected, $request->header('X-SePay-Signature', '')), 401);

        $data = json_decode($body, true, 32);
        foreach (['id', 'transferAmount'] as $key) {
            abort_unless(is_int($data[$key] ?? null) && $data[$key] > 0, 422);
        }
        foreach (['gateway', 'accountNumber', 'transferType'] as $key) {
            abort_unless(is_string($data[$key] ?? null) && filled($data[$key]), 422);
        }
        abort_unless(in_array($data['transferType'], ['in', 'out'], true)
            && $data['transferAmount'] <= 999999999999
            && ! isset($data['status']), 422);
        $date = $data['transactionDate'] ?? null;
        abort_unless(is_string($date) && preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/D', $date)
            && ($when = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $date))
            && $when->format('Y-m-d H:i:s') === $date && $when->getTimestamp() <= now()->timestamp + 300
            && (! array_key_exists('currency', $data) || $data['currency'] === 'VND')
            && array_key_exists('content', $data) && is_string($data['content']) && strlen($data['content']) <= 2000
            && (! isset($data['subAccount']) || is_string($data['subAccount']))
            && is_string($data['referenceCode'] ?? null) && trim($data['referenceCode']) !== '' && trim($data['referenceCode']) === $data['referenceCode'], 422);
        $memo = $data['content'];
        $code = $data['code'] ?? '';
        $ref = $data['referenceCode'] ?? '';
        abort_unless(is_string($memo) && is_string($code) && is_string($ref) && strlen($ref) <= 100, 422);
        $id = 'sepay:'.$mode.':'.$data['id'];
        $destination = $this->destination($data['gateway'], $data['accountNumber']);
        $bank = $this->checkout->bankAccount();
        $target = $this->destination(config('shop.sepay.gateway'), $bank['account']);
        $matches = preg_match_all('/(?<![A-Z0-9])LS[A-Z0-9]{14}(?![A-Z0-9])/', strtoupper($memo), $codes);
        $candidate = $matches === 1 ? $codes[0][0] : null;
        $state = match (true) {
            $data['transferType'] !== 'in' => 'outbound',
            $target !== $destination || filled($data['subAccount'] ?? null) => 'wrong_account',
            ! $candidate || ($code !== '' && strtoupper($code) !== $candidate) => 'invalid_memo',
            default => 'unknown_order',
        };
        $digest = hash('sha256', json_encode([$destination, $data['transferType'], $data['transferAmount'],
            $memo, $code, $ref, $data['subAccount'] ?? null, $date], JSON_THROW_ON_ERROR));

        try {
            DB::transaction(function () use ($id, $digest, $destination, $ref, $candidate, $data, $state, $date, $memo) {
                $eventId = DB::table('bank_events')->insertGetId([
                    'external_id' => $id, 'digest' => $digest, 'destination' => $destination,
                    'reference' => $ref ?: null, 'memo_code' => $candidate, 'amount' => $data['transferAmount'],
                    'transferred_at' => $date, 'memo' => encrypt($memo), 'state' => $state, 'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($state === 'unknown_order') {
                    $this->link($eventId, $candidate);
                }
            }, 5);
        } catch (UniqueConstraintViolationException $e) {
            $previous = DB::table('bank_events')->where('external_id', $id)->first();
            if (! $previous) {
                throw $e;
            }
            abort_unless(hash_equals($previous->digest, $digest), 409);
        }
    }

    // Luôn gọi trong giao dịch của webhook hoặc của quản trị viên.
    public function link(int $id, string $code, ?User $admin = null, ?string $note = null): void
    {
        if ($admin) {
            abort_unless($admin->active && $admin->role === 'owner' && filled($note), 403);
        }
        $event = DB::table('bank_events')->where('id', $id)->lockForUpdate()->first();
        $mode = $this->mode();
        abort_unless($event && $mode && str_starts_with($event->external_id, 'sepay:'.$mode.':')
            && in_array($event->state, ['invalid_memo', 'unknown_order', 'bank_mismatch'], true)
            && ! $event->payment_id, 409);
        $order = Order::where('code', $code)->lockForUpdate()->first();
        if (! $order || ! $order->bank_transfer || $order->bank_transfer !== $this->checkout->bankAccount()
            || $this->destination(config('shop.sepay.gateway'), $order->bank_transfer['account']) !== $event->destination) {
            if ($admin) {
                throw ValidationException::withMessages(['code' => 'Đơn hoặc tài khoản nhận không khớp.']);
            }
            if ($order) {
                DB::table('bank_events')->where('id', $id)->update(['state' => 'bank_mismatch']);
            }

            return;
        }
        if (! $admin && $event->transferred_at && $event->transferred_at < $order->created_at->format('Y-m-d H:i:s')) {
            DB::table('bank_events')->where('id', $id)->update(['state' => 'invalid_memo']);

            return;
        }
        $key = $event->reference
            ? hash('sha256', 'bank:'.$order->bank_transfer['account'].':'.strtoupper($event->reference))
            : hash('sha256', $event->external_id);
        if ($event->reference && DB::table('bank_events')->where('destination', $event->destination)->where('reference', $event->reference)->where('id', '<', $id)->whereNotIn('state', ['outbound', 'wrong_account'])->exists()) {
            DB::table('bank_events')->where('id', $id)->update(['state' => 'duplicate_reference']);

            return;
        }
        if (Payment::where('event_key', $key)->exists()) {
            DB::table('bank_events')->where('id', $id)->update(['state' => 'duplicate_reference']);

            return;
        }
        $this->checkout->releaseIfExpired($order);
        $before = Finance::snapshot($order);
        try {
            $payment = $order->payments()->create([
                'event_key' => $key, 'result' => $order->released_at ? 'late' : 'bank_received',
                'amount' => $event->amount, 'note' => $note, 'admin_id' => $admin?->id,
                'payload' => ['bank_reference' => $event->reference ?: $event->external_id, 'provider_id' => $event->external_id, 'transferred_at' => $event->transferred_at],
            ]);
        } catch (UniqueConstraintViolationException $error) {
            if (! Payment::where('event_key', $key)->lockForUpdate()->exists()) {
                throw $error;
            }
            DB::table('bank_events')->where('id', $id)->update(['state' => 'duplicate_reference']);

            return;
        }
        $this->ledger->refresh($order);
        Finance::log($order, $admin, ($admin ? 'match' : 'credit').' #'.$id, $before, $note ?? 'Webhook SePay', ['payment' => $payment->id]);
        DB::table('bank_events')->where('id', $id)->update([
            'state' => 'linked', 'payment_id' => $payment->id, 'updated_at' => now(),
        ]);
    }
}
