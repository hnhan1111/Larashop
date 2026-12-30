@extends('layout')
@section('title','Đặt hàng')
@section('body')
<h1 class="mb-4">Đặt hàng</h1>
<form method="post" action="{{ route('checkout') }}" class="row g-4">@csrf<input type="hidden" name="checkout_token" value="{{ $intent }}">
<div class="col-lg-8"><section class="surface p-4">
<h2 class="h5 mb-3">Thông tin giao hàng</h2>
@foreach(['name'=>'Họ và tên','phone'=>'Điện thoại','address'=>'Địa chỉ'] as $key=>$label)
<div class="mb-3"><label for="ship-{{ $key }}" class="form-label">{{ $label }}</label><input class="form-control" id="ship-{{ $key }}" name="{{ $key }}" @if($key==='phone') type="tel" @endif value="{{ old($key,auth()->user()->{$key}) }}" required></div>
@endforeach
<div class="mb-4"><label for="ship-note" class="form-label">Ghi chú</label><textarea class="form-control" id="ship-note" name="note" maxlength="1000">{{ old('note') }}</textarea></div>
<fieldset><legend class="h5">Thanh toán</legend>
<div class="form-check"><input class="form-check-input" id="pay-cod" type="radio" name="method" value="cod" @checked(old('method','cod')==='cod')><label class="form-check-label" for="pay-cod">Thanh toán khi nhận hàng (COD)</label></div>
<div class="form-check"><input class="form-check-input" id="pay-vnp" type="radio" name="method" value="vnpay" @disabled(!$vnpay) @checked($vnpay&&old('method')==='vnpay')><label class="form-check-label" for="pay-vnp">VNPay @unless($vnpay) (chưa cấu hình) @endunless</label></div>
@if($bank)
<div class="form-check"><input class="form-check-input" id="pay-bank" type="radio" name="method" value="bank" @checked(old('method')==='bank')><label class="form-check-label" for="pay-bank">Chuyển khoản ngân hàng sau khi đặt hàng @if(config('shop.sepay.mode')==='simulation') (SIMULATION · Không chuyển tiền thật) @endif</label></div>
@endif
</fieldset></section></div>
<div class="col-lg-4"><section class="surface p-4"><h2 class="h5 mb-3">Tóm tắt đơn hàng</h2>
<ul class="list-unstyled">
@foreach($quote['lines'] as $line)
    @php($sku = $line['sku'])
    <li class="small mb-2">
        <div>{{ $sku->product->name }} × {{ $line['quantity'] }}</div>
        <div class="text-secondary">Mã hàng: {{ $sku->sku }} @foreach($sku->options as $key=>$value) · {{ $key }} {{ $value }} @endforeach</div>
    </li>
@endforeach
</ul>
@include('parts.totals')
<button class="btn btn-primary w-100">Xác nhận đặt hàng</button>
</section></div>
</form>
@endsection
