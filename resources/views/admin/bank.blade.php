@extends('layout')
@section('title','Đối soát SePay')
@section('body')
<h1>Đối soát SePay</h1>
@php($labels=['open'=>'Chưa ghép','linked'=>'Đã ghép','wrong_account'=>'Sai tài khoản','invalid_memo'=>'Thiếu hoặc sai nội dung','unknown_order'=>'Không thấy đơn','bank_mismatch'=>'Đích không khớp','duplicate_reference'=>'Trùng tham chiếu','outbound'=>'Tiền ra'])
@php($vnd=fn($a)=>number_format($a,0,',','.').' ₫')
<p>Kiểm tra sao kê và người chuyển trước khi ghép. <a href="{{ route('admin.finance') }}">Phiếu hoàn và nhật ký</a></p>
<form class="row g-2 mb-3">
<div class="col-sm-5"><input name="q" class="form-control" placeholder="Mã giao dịch, tham chiếu hoặc mã nhận diện" value="{{ request('q') }}"></div>
<div class="col-sm-4"><select class="form-select" name="state" aria-label="Trạng thái"><option value="">Tất cả giao dịch</option>@foreach($labels as $key=>$label)<option value="{{ $key }}" @selected(request('state')===$key)>{{ $label }}</option>@endforeach</select></div>
<div class="col-auto"><button class="btn btn-primary">Tìm giao dịch</button></div>
</form>
@if($preview && $order)
@php($after=$order->paid_amount+$preview->amount)
<section class="surface p-4 mb-3 border border-primary">
<h2 class="h5">Xem trước · {{ $order->code }}</h2>
<p>{{ $order->name }} · Tổng đơn {{ $vnd($order->total) }} · Hiện có {{ $vnd($order->paid_amount) }}</p>
<p>#{{ $preview->id }} · {{ $preview->reference }} · Cộng {{ $vnd($preview->amount) }} → <strong>{{ $vnd($after) }}</strong></p>
<p>{{ $order->released_at || ($order->awaitingPayment() && $order->expires_at?->isPast())?'Tiền muộn, cần đối soát toàn bộ':($after>$order->total?'Thừa '.$vnd($after-$order->total):($after==$order->total?'Đủ tiền':'Thiếu '.$vnd($order->total-$after))) }}</p>
<form method="post" action="{{ route('admin.bank.link',$preview->id) }}">@csrf
<input type="hidden" name="code" value="{{ $order->code }}"><input type="hidden" name="version" value="{{ $order->trackingVersion() }}">
<label><input type="checkbox" required name="verified" value="1"> Tôi đã xác minh chứng từ và mã đơn</label>
<input name="note" class="form-control my-2" placeholder="Căn cứ đối chiếu" required minlength="5" maxlength="500">
<button class="btn btn-primary">Gắn và ghi nhận</button></form></section>
@elseif($preview)<p class="alert alert-warning">Không tìm thấy đơn.</p>@endif
<datalist id="codes">@foreach($orders as $code)<option value="{{ $code }}">@endforeach</datalist>
@forelse($events as $event)
<section class="surface p-3 mb-3 text-break">
<div class="d-flex justify-content-between flex-wrap"><h2 class="h5">{{ $labels[$event->state]??$event->state }}</h2><strong>{{ $vnd($event->amount) }}</strong></div>
<p class="small">{{ $event->transferred_at??$event->created_at }} · {{ $event->external_id }} · {{ $event->reference??'—' }} · {{ $event->memo?decrypt($event->memo):$event->memo_code }}</p>
@if(in_array($event->state,['invalid_memo','unknown_order','bank_mismatch']))
<form class="d-flex flex-wrap gap-2"><input type="hidden" name="preview" value="{{ $event->id }}"><input class="form-control w-auto" list="codes" placeholder="Tìm mã đơn" name="code" required pattern="LS[A-Z0-9]{14}"><button class="btn btn-outline-primary">Xem trước</button></form>
@elseif($event->payment_id)
@php($p=\App\Models\Payment::find($event->payment_id))
<a href="{{ route('admin.order',$p->order_id) }}">Xem đơn #{{ $p->order_id }} · {{ $p->result==='late'?'Tiền muộn':'Đã ghi có' }}</a>
@if($p->admin_id && $p->result==='bank_received')
<details><summary>Đảo ghép nhầm trước khi xử lý đơn</summary><form method="post" action="{{ route('admin.bank.undo',$event->id) }}">@csrf<input name="note" minlength="5" maxlength="500" required placeholder="Lý do đảo"><button class="btn btn-outline-danger">Đảo ghép</button></form></details>
@endif
@endif
</section>
@empty<p>Không có giao dịch.</p>@endforelse
{{ $events->links() }}
@endsection
