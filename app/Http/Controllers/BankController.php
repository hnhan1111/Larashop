<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
use App\Services\BankWebhook;
use App\Services\Checkout;
use App\Services\Finance;
use App\Services\Reconciliation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BankController extends Controller
{
    public function receive(Request $request, BankWebhook $webhook)
    {
        $webhook->handle($request);

        return response()->json(['success' => true]);
    }

    public function index(Request $request)
    {
        $request->validate(['q' => 'nullable|string|max:100', 'state' => 'nullable|string|max:32', 'preview' => 'nullable|integer', 'code' => 'nullable|string|max:16']);
        $query = DB::table('bank_events')->orderByDesc('id');
        if ($request->filled('q')) {
            $query->whereAny(['reference', 'external_id', 'memo_code'], 'like', '%'.$request->q.'%');
        }
        if ($request->state === 'open') {
            $query->whereIn('state', ['invalid_memo', 'unknown_order', 'bank_mismatch']);
        } elseif ($request->filled('state')) {
            $query->where('state', $request->state);
        }
        $events = $query->paginate(20)->withQueryString();
        $order = $request->filled('code') ? Order::whereCode(strtoupper($request->code))->first() : null;
        $preview = $request->filled('preview') ? DB::table('bank_events')->find($request->integer('preview')) : null;
        $orders = Order::whereNotNull('bank_transfer')->latest('id')->limit(60)->pluck('code');

        return view('admin.bank', compact('events', 'order', 'preview', 'orders'));
    }

    public function link(Request $request, int $id, BankWebhook $webhook)
    {
        $data = $request->validate(['code' => ['required', 'string', 'regex:/^LS[A-Z0-9]{14}$/D'], 'note' => 'required|string|min:5|max:500', 'version' => 'required|string', 'verified' => 'accepted']);
        DB::transaction(function () use ($request, $id, $data, $webhook) {
            $event = DB::table('bank_events')->lockForUpdate()->find($id);
            abort_unless($event && ! $event->payment_id, 409);
            $order = Order::whereCode($data['code'])->lockForUpdate()->firstOrFail();
            abort_unless(hash_equals($order->trackingVersion(), $data['version']), 409);
            $webhook->link($id, $data['code'], $request->user(), $data['note']);
        }, 5);

        return to_route('admin.bank')->with('notice', 'Đã đối chiếu. Kiểm tra kết quả ghi có hoặc trùng tham chiếu bên dưới.');
    }

    public function undo(Request $request, int $id, Reconciliation $ledger, Checkout $checkout)
    {
        $note = $request->validate(['note' => 'required|string|min:5|max:500'])['note'];
        DB::transaction(function () use ($request, $id, $note, $ledger, $checkout) {
            $event = DB::table('bank_events')->lockForUpdate()->find($id);
            abort_unless($event && $event->state === 'linked', 409);
            $payment = Payment::findOrFail($event->payment_id);
            $o = Order::lockForUpdate()->findOrFail($payment->order_id);
            abort_unless($payment->admin_id && $payment->result === 'bank_received' && $o->status === 'pending' && ! $o->released_at
            && $o->expires_at?->isFuture() && $o->bank_transfer === $checkout->bankAccount()
            && ! $o->payments()->whereIn('result', ['waived', 'refund'])->exists()
            && ! DB::table('refund_requests')->where('order_id', $o->id)->exists(), 409);
            $before = Finance::snapshot($o) + ['payment' => $payment->id, 'amount' => $payment->amount];
            // Preserve the original entry but exclude it from totals. Free only its reference.
            $payment->update(['result' => 'reversed', 'event_key' => hash('sha256', 'reversed:'.$payment->id)]);
            DB::table('bank_events')->where('id', $id)->update(['payment_id' => null, 'state' => 'invalid_memo', 'updated_at' => now()]);
            $ledger->refresh($o);
            Finance::log($o, $request->user(), 'undo #'.$id, $before, $note);
        }, 5);

        return to_route('admin.bank')->with('notice', 'Đã đảo bút toán ghép. Hãy kiểm tra lại đơn trước khi ghép mới.');
    }

    public function history()
    {
        $tickets = DB::table('refund_requests')->orderByDesc('id')->paginate(12, ['*'], 'tickets')->withQueryString();
        $audits = DB::table('finance_audits')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('admin.finance', compact('tickets', 'audits'));
    }

    public function refund(Request $request, Order $order, Finance $finance)
    {
        $data = $request->validate(['action' => 'required|in:propose,approve,reject,record', 'ticket' => 'required_unless:action,propose|integer', 'note' => 'required|string|min:5|max:500', 'proof' => ['required_if:action,record', 'regex:/^[A-Za-z0-9_.-]{6,80}$/D'], 'amount' => 'required_if:action,record,propose|integer|min:1']);
        $finance->refund($order,$request->user(),$data);

        return to_route('admin.finance')->with('notice','Đã cập nhật phiếu. Hệ thống không chuyển tiền.');
    }
}
