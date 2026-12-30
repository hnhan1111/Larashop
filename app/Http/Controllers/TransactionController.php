<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Services\Reconciliation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TransactionController extends Controller
{
    public function __invoke(Request $request)
    {
        $results = Reconciliation::RESULTS;
        $filters = $request->validate([
            'q' => 'nullable|string|max:100',
            'result' => ['nullable', Rule::in(array_keys($results))],
            'review' => 'nullable|in:pending,done',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
        ]);

        $query = Payment::query()->join('orders', 'orders.id', '=', 'payments.order_id');
        if (filled($filters['q'] ?? null)) {
            $term = '%'.$filters['q'].'%';
            $query->where(fn ($q) => $q->where('orders.code', 'like', $term)
                ->orWhere('payments.transaction_no', 'like', $term)
                ->orWhere('payments.payload->bank_reference', 'like', $term)
                ->orWhere('payments.payload->provider_id', 'like', $term)
                ->orWhere('payments.note', 'like', $term));
        }
        if ($result = $filters['result'] ?? null) {
            $query->where('payments.result', $result);
        }
        if (($filters['review'] ?? null) === 'pending') {
            $query->whereNotNull('payments.vnpay_transaction_no')
                ->whereColumn('payments.amount', '!=', 'orders.total')
                ->whereNull('payments.amount_reviewed_at');
        } elseif (($filters['review'] ?? null) === 'done') {
            $query->whereNotNull('payments.amount_reviewed_at');
        }
        if ($filters['from'] ?? null) {
            $query->where('payments.created_at', '>=', $request->date('from')->startOfDay());
        }
        if ($filters['to'] ?? null) {
            $query->where('payments.created_at', '<', $request->date('to')->startOfDay()->addDay());
        }

        // Tính toàn bộ kết quả lọc, không cộng các khoản miễn hoặc giao dịch thất bại.
        $received = (int) (clone $query)->whereIn('payments.result', Reconciliation::CREDIT)->sum('payments.amount');
        $refunded = (int) (clone $query)->where('payments.result', 'refund')->sum('payments.amount');
        $transactions = $query->leftJoin('users as staff', 'staff.id', '=', 'payments.admin_id')
            ->select(['payments.*', 'orders.code', 'orders.method', 'orders.total as order_total', 'staff.name as staff_name'])
            ->orderByDesc('payments.created_at')->orderByDesc('payments.id')
            ->paginate(15)->withQueryString();
        $unmatched = DB::table('bank_events')->whereNotIn('state', ['linked', 'outbound'])->count();

        return view('admin.transactions', compact('transactions', 'filters', 'results', 'received', 'refunded', 'unmatched'));
    }
}
