@extends('layout')
@section('title','Giỏ hàng')
@section('body')
<a class="back-shop" href="{{ route('catalog') }}">← Tiếp tục mua sắm</a>
<h1 class="purchase-title">Giỏ hàng</h1>
@if(!$quote['lines'] && !$quote['missing'])<div class="surface p-5 text-center"><p>Giỏ hàng của bạn đang trống.</p><a href="{{ route('catalog') }}" class="btn btn-primary">Mua sắm</a></div>
@else
<div class="row g-4">
<div class="col-lg-8">
@foreach($quote['lines'] as $line)
@php
    $sku=$line['sku'];
@endphp
<div class="surface p-3 mb-3 cart-line">
<img src="{{ $sku->product->imageUrl() }}" alt="" class="cart-photo" loading="lazy">
<div><h2 class="h6"><a href="{{ route('product',$sku->product->slug) }}">{{ $sku->product->name }}</a></h2><p class="small text-secondary mb-1">Mã hàng: {{ $sku->sku }} @foreach($sku->options as $key=>$value) · {{ $key }} {{ $value }} @endforeach</p><p class="price mb-1">{{ number_format($sku->price,0,',','.') }} ₫</p>@unless($line['available'])<p class="text-danger small mb-0">Số lượng đã chọn vượt quá số lượng còn hàng hoặc mặt hàng đã ngừng bán.</p>@endunless</div>
<div class="ms-md-auto d-flex gap-2 flex-wrap">
<form method="post" action="{{ route('cart.item') }}" class="d-flex gap-2 align-items-end">@csrf<input name="sku_id" value="{{ $sku->id }}" type="hidden"><input name="action" value="set" type="hidden"><div><label class="form-label small" for="qty-{{ $sku->id }}">Số lượng</label><input class="form-control qty-input" id="qty-{{ $sku->id }}" type="number" name="quantity" value="{{ $line['quantity'] }}" min="1" max="99" required></div><button class="btn btn-outline-primary">Cập nhật</button></form>
<form method="post" action="{{ route('cart.item') }}" class="align-self-end">@csrf<input name="sku_id" value="{{ $sku->id }}" type="hidden"><input name="action" value="set" type="hidden"><input name="quantity" value="0" type="hidden"><button class="btn btn-outline-danger" aria-label="Xóa {{ $sku->product->name }} (mã {{ $sku->sku }}) khỏi giỏ"><i class="fa-solid fa-trash"></i></button></form>
</div>
</div>
@endforeach
@foreach($quote['missing'] as $id)
<form class="surface p-3 mb-3" method="post" action="{{ route('cart.item') }}">@csrf<input name="sku_id" value="{{ $id }}" type="hidden"><input name="action" value="set" type="hidden"><input name="quantity" value="0" type="hidden">Sản phẩm đã bị xóa. <button class="btn btn-outline-danger ms-2">Xóa khỏi giỏ</button></form>
@endforeach
</div>
<div class="col-lg-4"><section class="surface p-4 order-summary">
<h2 class="h5 mb-3">Tóm tắt đơn hàng</h2>
<form class="mb-3" method="post" action="{{ route('cart.voucher') }}">@csrf<label class="form-label" for="cart-code">Mã giảm giá</label><div class="input-group"><input class="form-control" id="cart-code" name="code" value="{{ $state['voucher'] ?? '' }}" maxlength="40"><button class="btn btn-outline-primary">Áp dụng</button></div></form>
@if(!empty($state['voucher']))<form method="post" action="{{ route('cart.voucher') }}" class="mb-2">@csrf<button class="btn btn-link p-0">Bỏ mã giảm giá</button></form>@endif
@if($quote['failedVoucher'])<p class="text-danger small">Voucher không còn hợp lệ với giỏ hàng này.</p>@endif
@include('parts.totals')
@if($quote['valid']&&!$quote['failedVoucher'])<a class="btn btn-primary w-100" href="{{ route('checkout') }}">Tiến hành đặt hàng</a>@endif
</section></div></div>
@endif
@endsection
