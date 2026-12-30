@extends('layout')
@section('title','Khuyến mãi')
@section('body')
<section class="title-band promo-band"><i class="fa-solid fa-ticket fs-2 mb-3"></i><h1>Mã giảm giá & ưu đãi</h1><p class="mb-0">Sao chép mã hoặc áp dụng trực tiếp vào giỏ hàng.</p></section>
<div class="row g-4 mt-2">@forelse($vouchers as $voucher)
<div class="col-md-6 col-lg-4"><article class="surface ticket p-4 h-100">
<p class="h2 text-primary fw-bold">{{ $voucher->type==='percent'?$voucher->value.'%':number_format($voucher->value,0,',','.').' ₫' }}</p>
<p class="mb-2">Đơn tối thiểu <strong>{{ number_format($voucher->minimum,0,',','.') }} ₫</strong></p>
<p class="mb-2">Hạn dùng <time datetime="{{ $voucher->ends_at->toDateString() }}">{{ $voucher->ends_at->format('d/m/Y H:i') }}</time></p>
<p>Còn {{ $voucher->limit===null?'không giới hạn':($voucher->limit-$voucher->used) }} lượt</p>
<div class="d-flex gap-2 align-items-center ticket-code"><code>{{ $voucher->code }}</code><button class="btn btn-sm btn-outline-primary ms-auto" data-copy="{{ $voucher->code }}">Sao chép</button></div>
<form method="post" action="{{ route('cart.voucher') }}" class="mt-3">@csrf<input type="hidden" name="code" value="{{ $voucher->code }}"><button class="btn btn-primary w-100">Áp dụng vào giỏ</button></form>
</article></div>
@empty<div class="col"><p class="surface p-4">Hiện chưa có mã giảm giá công khai.</p></div>@endforelse</div>
<div class="mt-4">{{ $vouchers->links() }}</div>
@endsection
