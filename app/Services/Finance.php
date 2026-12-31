<?php

namespace App\Services;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Finance
{
    public static function snapshot(Order $order): array
    {
        return $order->only(['code', 'status', 'payment_status', 'paid_amount', 'released_at']);
    }

    public static function log(Order $order, ?User $actor, string $action, array $before, string $reason, array $extra = []): void
    {
        DB::table('finance_audits')->insert([
            'actor_id' => $actor?->id, 'order_id' => $order->id, 'action' => $action, 'reason' => $reason,
            'previous' => json_encode($before, JSON_THROW_ON_ERROR),
            'current' => json_encode(self::snapshot($order) + $extra, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }

    // The order lock serializes refunds with new bank credits and cancellations.
    public function refund(Order $order, User $actor, array $data): void
    {
        abort_unless($actor->active && $actor->role === 'owner', 403);
        DB::transaction(function () use ($order, $actor, $data) {
            $o = Order::lockForUpdate()->findOrFail($order->id);
            $before = self::snapshot($o);
            $ledger = app(Reconciliation::class);
            $amount = $ledger->refundable($o);
            $ticket = DB::table('refund_requests')->where('order_id', $o->id)->whereIn('state', ['pending', 'approved'])->lockForUpdate()->first();
            $action = $data['action'];
            $note = $data['note'];
            $changes = ['updated_at' => now()];
            if ($action === 'propose') {
                abort_if($ticket || ! $amount || $amount !== (int) $data['amount'], 409);
                $id = DB::table('refund_requests')->insertGetId(['order_id' => $o->id, 'maker' => $actor->id, 'reason' => $note, 'amount' => $amount, 'state' => 'pending', 'created_at' => now()] + $changes);
                $state = 'pending';
            } else {
                abort_unless($ticket && $ticket->id == (int) $data['ticket'], 409);
                $id = $ticket->id;
                $before['ticket'] = $ticket->state;
                if ($action === 'record') {
                    abort_unless($ticket->state === 'approved' && $ticket->reviewer != $actor->id && $amount >= (int) $ticket->amount && (int) $ticket->amount === (int) $data['amount'], 409);
                    $changes['proof'] = strtoupper($data['proof']);
                    $changes['recorder'] = $actor->id;
                    $state = 'recorded';
                    $ledger->refund($o, 'Phiếu #'.$id.' · '.$changes['proof'].' · '.$note, $actor, (int) $ticket->amount);
                } else {
                    abort_if($ticket->maker == $actor->id, 403);
                    abort_unless($ticket->state === 'pending' && ($action === 'reject' || $ticket->amount == $amount), 409);
                    $changes['reviewer'] = $actor->id;
                    $state = $action === 'approve' ? 'approved' : 'rejected';
                }
                try {
                    DB::table('refund_requests')->where('id', $id)->update(['state' => $state] + $changes);
                } catch (UniqueConstraintViolationException) {
                    throw ValidationException::withMessages(['proof' => 'Chứng từ đã được ghi nhận.']);
                }
            }
            self::log($o, $actor, 'refund.'.$state.' #'.$id, $before, $note, ['ticket' => $state, 'amount' => $ticket->amount ?? $amount]);
        }, 5);
    }
}
