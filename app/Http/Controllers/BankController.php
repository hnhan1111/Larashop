<?php

namespace App\Http\Controllers;

use App\Services\BankWebhook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BankController extends Controller
{
    public function receive(Request $request, BankWebhook $webhook)
    {
        $webhook->handle($request);

        return response()->json(['success' => true]);
    }

    public function index()
    {
        $events = DB::table('bank_events')->whereNotIn('state', ['linked', 'outbound'])
            ->orderByDesc('id')->paginate(25);

        return view('admin.bank', compact('events'));
    }

    public function link(Request $request, int $id, BankWebhook $webhook)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'regex:/^LS[A-Z0-9]{14}$/D'],
            'note' => 'required|string|min:5|max:500',
        ]);
        DB::transaction(fn () => $webhook->link($id, $data['code'], $request->user(), $data['note']), 5);

        return back()->with('notice', 'Đã xử lý giao dịch. Kiểm tra lịch sử đơn và các mã tham chiếu trùng.');
    }
}
