@extends('layout')
@section('title','Đối soát giao dịch ngân hàng')
@section('body')
<a href="{{ route('admin.transactions') }}">← Lịch sử giao dịch</a>
<h1>Giao dịch chờ đối soát</h1>
<p>Kiểm tra mã tham chiếu, tài khoản và số tiền trên sao kê trước khi gắn đơn. Gắn đơn sẽ ghi nhận toàn bộ khoản thu.</p>
@php($labels = ['wrong_account'=>'Sai tài khoản hoặc tài khoản ảo', 'invalid_memo'=>'Nội dung thiếu hoặc không rõ', 'unknown_order'=>'Không tìm thấy đơn', 'bank_mismatch'=>'Đơn không khớp tài khoản', 'duplicate_reference'=>'Trùng tham chiếu'])
@forelse($events as $event)
<section class="surface p-3 mb-3 tx-event">
<h2 class="h5">{{ $labels[$event->state] ?? $event->state }} · {{ number_format($event->amount,0,',','.') }} ₫</h2>
<p>{{ $event->created_at }} · {{ $event->external_id }} · Tham chiếu {{ $event->reference ?? '—' }} · Mã nhận diện {{ $event->memo_code ?? '—' }}</p>
@if(in_array($event->state,['invalid_memo','unknown_order','bank_mismatch'],true))
<form class="row g-2" method="post" action="{{ route('admin.bank.link',$event->id) }}">@csrf
<label class="col-md-3">Mã đơn đã đối chiếu<input class="form-control" name="code" required pattern="LS[A-Z0-9]{14}"></label>
<label class="col-md-6">Căn cứ đối chiếu<input class="form-control" name="note" required minlength="5" maxlength="500"></label>
<div class="col-md-3 align-self-end"><button class="btn btn-primary">Gắn và ghi nhận</button></div>
</form>
@else
<p>Đã khóa ghi có. Kiểm tra với ngân hàng.</p>
@endif
</section>
@empty
<p>Không có giao dịch cần xử lý.</p>
@endforelse
{{ $events->links() }}
@endsection
