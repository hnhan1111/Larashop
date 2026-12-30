@extends('layout')
@section('title', 'Giao dịch')
@section('body')
@php $money = fn($amount) => number_format($amount, 0, ',', '.').' ₫'; @endphp
<div class="tx-page">
    <header class="tx-heading">
        <div>
            <h1>Giao dịch</h1>
            <p class="mb-0">Theo dõi các khoản thu, hoàn tiền và đối soát theo đơn hàng.</p>
        </div>
        <a class="btn btn-primary" href="{{ route('admin.bank') }}">
            <i class="fa-solid fa-building-columns me-2" aria-hidden="true"></i>Đối soát ngân hàng
            <span class="tx-count">{{ $unmatched }}</span>
        </a>
    </header>
    <nav class="tx-tabs" aria-label="Lọc nhanh giao dịch">
        @php $active = ($filters['review'] ?? null) ? ['review' => $filters['review']] : (($filters['result'] ?? null) === 'refund' ? ['result' => 'refund'] : []); @endphp
        @foreach([
            ['Tất cả', []],
            ['Chờ duyệt VNPay', ['review' => 'pending']],
            ['Đã duyệt VNPay', ['review' => 'done']],
            ['Lịch sử hoàn tiền', ['result' => 'refund']],
        ] as [$text, $params])
            <a href="{{ route('admin.transactions', array_merge(array_intersect_key($filters, array_flip(['q','from','to'])), $params)) }}"
               @if($active === $params) aria-current="page" @endif>{{ $text }}</a>
        @endforeach
    </nav>
    <form action="{{ route('admin.transactions') }}" class="tx-form" method="get">
        @if($filters['review'] ?? null)<input type="hidden" name="review" value="{{ $filters['review'] }}">@endif
        <label>Tìm kiếm<input class="form-control" name="q" type="search" maxlength="100" placeholder="Mã đơn, giao dịch, chứng từ" value="{{ $filters['q'] ?? '' }}"></label>
        <label>Loại giao dịch<select class="form-select" name="result">
            <option value="">Tất cả loại</option>
            @foreach($results as $key => $label)
                <option value="{{ $key }}" @selected(($filters['result'] ?? '') === $key)>{{ $label }}</option>
            @endforeach
        </select></label>
        <label>Từ ngày<input class="form-control" name="from" type="date" value="{{ $filters['from'] ?? '' }}"></label>
        <label>Đến ngày<input class="form-control" name="to" type="date" value="{{ $filters['to'] ?? '' }}"></label>
        <div class="tx-actions">
            <button type="submit" class="btn btn-primary">Lọc</button>
            <a href="{{ route('admin.transactions') }}" class="btn btn-outline-primary">Xóa lọc</a>
        </div>
    </form>
    <dl class="tx-summary" aria-label="Tổng theo bộ lọc hiện tại">
        @foreach(['Đã thu' => $received, 'Đã hoàn' => $refunded, 'Thu ròng' => $received - $refunded] as $label => $value)
        <div><dt>{{ $label }}</dt><dd>{{ $money($value) }}</dd></div>
        @endforeach
    </dl>
    <div class="tx-panel">
        <h2>{{ number_format($transactions->total(), 0, ',', '.') }} giao dịch <span>· Mới nhất trước</span></h2>
        @if($transactions->isNotEmpty())
        <table class="tx-table">
            <caption class="visually-hidden">Lịch sử giao dịch theo bộ lọc, đơn vị đồng</caption>
            <thead><tr>
                <th scope="col">Đơn hàng</th><th scope="col">Nguồn ghi nhận</th>
                <th scope="col">Giao dịch</th><th scope="col">Số tiền</th><th scope="col">Đối soát</th>
            </tr></thead>
            <tbody>
            @foreach($transactions as $entry)
                @php
                    $provider = $entry->payload['provider_id'] ?? null;
                    $reference = $entry->payload['bank_reference'] ?? $entry->transaction_no;
                    $source = match (true) {
                        $provider !== null => str_starts_with($provider, 'sepay:simulation:') ? 'SePay · SIMULATION' : 'SePay',
                        isset($entry->payload['bank_reference']) => 'Sao kê',
                        in_array($entry->result, ['waived','refund','manual'], true) => 'Thủ công',
                        $entry->method === 'cod' => 'COD',
                        default => 'VNPay',
                    };
                    $pending = $entry->vnpay_transaction_no && $entry->amount != $entry->order_total && ! $entry->amount_reviewed_at;
                    $tone = match ($entry->result) {
                        'failed' => 'error',
                        'late','underpaid','overpaid','duplicate_success' => 'warning',
                        'waived','refund' => 'neutral',
                        default => 'success',
                    };
                @endphp
                <tr>
                    <td data-label="Đơn hàng">
                        <a class="tx-order" href="{{ route('admin.order', $entry->order_id) }}">{{ $entry->code }} <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
                        <small>{{ $entry->created_at?->format('d/m/Y · H:i') }}</small>
                    </td>
                    <td data-label="Nguồn ghi nhận">{{ $source }}<small>{{ $reference ?? 'GD #'.$entry->id }}</small>
                        @if($provider && $provider !== $reference)<small>{{ $provider }}</small>@endif
                    </td>
                    <td data-label="Giao dịch"><span class="tx-pill tx-{{ $tone }}">{{ $results[$entry->result] ?? $entry->result }}</span></td>
                    <td data-label="Số tiền"><strong>{{ $entry->result === 'refund' ? '−' : '' }}{{ $money($entry->amount) }}</strong>
                        @if(in_array($entry->result, ['failed','waived'], true))<small>Không tính vào thu</small>@endif
                    </td>
                    <td data-label="Đối soát">
                        @if($pending)
                            <a href="{{ route('admin.order', $entry->order_id) }}">Kiểm tra lệch tiền</a>
                        @elseif($entry->amount_reviewed_at)
                            Đã duyệt <small>{{ $entry->amount_reviewed_at->format('d/m/Y · H:i') }}</small>
                        @endif
                        @if($entry->staff_name)<small>{{ $entry->staff_name }}</small>@endif
                        @if($entry->note)
                            <details><summary>Ghi chú</summary>{{ $entry->note }}</details>
                        @elseif(!$entry->staff_name && !$pending && !$entry->amount_reviewed_at)
                            —
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @else
            <div class="tx-empty"><p>Không có giao dịch phù hợp.</p><a href="{{ route('admin.transactions') }}">Xem tất cả giao dịch</a></div>
        @endif
    </div>
    {{ $transactions->links() }}
</div>
@endsection
