@extends('layout')
@section('title','Phiếu hoàn và nhật ký')
@section('body')
<h1>Phiếu hoàn tiền</h1>
<p>Chỉ ghi nhận sau khi kiểm tra chứng từ bên ngoài. Website không tự chuyển tiền.</p>
@foreach($tickets as $t)
<section class="surface p-3 mb-3 text-break">
<h2 class="h5">#{{ $t->id }} · {{ number_format($t->amount,0,',','.') }} ₫ · {{ ['pending'=>'Chờ duyệt','approved'=>'Chờ chứng từ','recorded'=>'Đã xác nhận','rejected'=>'Từ chối'][$t->state] }}</h2>
<p><a href="{{ route('admin.order',$t->order_id) }}">Đơn #{{ $t->order_id }}</a> · Lập #{{ $t->maker }} · Duyệt {{ $t->reviewer??'—' }} · Ghi nhận {{ $t->recorder??'—' }} · {{ $t->proof }}</p><p>{{ $t->reason }}</p>
@if(($t->state==='pending' && $t->maker!=auth()->id())||($t->state==='approved' && $t->reviewer!=auth()->id()))
<form class="d-flex flex-wrap gap-2" method="post" action="{{ route('admin.refund',$t->order_id) }}">@csrf
<input name="ticket" type="hidden" value="{{ $t->id }}"><input name="amount" type="hidden" value="{{ $t->amount }}">
<input class="form-control w-auto" name="note" placeholder="Lý do xác minh" minlength="5" maxlength="500" required>
@if($t->state==='pending')
<button class="btn btn-primary" name="action" value="approve">Duyệt</button><button class="btn btn-outline-danger" name="action" value="reject">Từ chối</button>
@else
<input class="form-control w-auto" name="proof" placeholder="Mã chứng từ" required minlength="6"><button name="action" value="record" class="btn btn-primary">Xác nhận đã hoàn</button>
@endif
</form>
@endif
</section>
@endforeach
{{ $tickets->links() }}
<h2 class="h4 mt-4">Nhật ký tài chính</h2>
@foreach($audits as $a)
@php($old=json_decode($a->previous))
@php($new=json_decode($a->current))
<div class="surface p-3 mb-2 text-break"><strong>{{ $a->action }} · {{ $new->code }}</strong> · {{ $a->created_at }} · {{ $a->actor_id?'#'.$a->actor_id:'Hệ thống' }}
<div>{{ $old->status }} / {{ $old->payment_status }} / {{ $old->paid_amount }} → {{ $new->status }} / {{ $new->payment_status }} / {{ $new->paid_amount }} ₫</div>
<small>{{ $a->reason }}</small></div>
@endforeach
{{ $audits->links() }}
@endsection
