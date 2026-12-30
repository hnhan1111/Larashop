@extends('layout')
@section('title','Đặt hàng')
@section('body')
<nav class="purchase-path" aria-label="Quy trình mua hàng"><a href="{{ route('cart') }}">Giỏ hàng</a><i class="fa-solid fa-chevron-right"></i><strong aria-current="step">Đặt hàng</strong><i class="fa-solid fa-chevron-right"></i> Xác nhận</nav>
<h1 class="purchase-title">Đặt hàng</h1>
<form method="post" action="{{ route('checkout') }}" class="row g-4 checkout-form">
@csrf
<input type="hidden" name="checkout_token" value="{{ $intent }}">
<div class="col-lg-7">
<section class="surface purchase-panel">
<h2><span>01</span> Thông tin giao hàng</h2>
<div class="row g-3">
@foreach(['name'=>['Họ và tên','name',100],'phone'=>['Điện thoại','tel',20],'address'=>['Địa chỉ','street-address',255]] as $key=>[$label,$autocomplete,$length])
<div class="{{ $key==='address'?'col-12':'col-sm-6' }}">
<label for="ship-{{ $key }}" class="form-label">{{ $label }}</label>
<input class="form-control @error($key) is-invalid @enderror" id="ship-{{ $key }}" name="{{ $key }}" autocomplete="{{ $autocomplete }}" maxlength="{{ $length }}" @if($key==='phone') type="tel" @endif value="{{ old($key,auth()->user()->{$key}) }}" required>
@error($key)<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>
@endforeach
<div class="col-12"><label for="ship-note" class="form-label">Ghi chú <span class="text-secondary fw-normal">(không bắt buộc)</span></label>
<textarea class="form-control" rows="2" id="ship-note" name="note" maxlength="1000" placeholder="Ví dụ, giao hàng trong giờ hành chính">{{ old('note') }}</textarea></div>
</div>
</section>
@php
    $canVnp = $vnpay && $quote['total']>=5000 && $quote['total']<1000000000;
    $canBank = $bank && $quote['total']>0;
    $options = [
        'vnpay'=>['VNPay','fa-credit-card',$canVnp?'Thanh toán trên cổng VNPay. Đơn được giữ trong 15 phút.':($vnpay?'Giá trị đơn nằm ngoài hạn mức VNPay.':'VNPay chưa được cấu hình.'),$canVnp],
        'cod'=>['Thanh toán khi nhận hàng (COD)','fa-truck','Trả tiền cho nhân viên giao hàng khi nhận sản phẩm.',true],
    ];
    if ($canBank) {
        $options['bank']=['Chuyển khoản ngân hàng sau khi đặt hàng','fa-building-columns',match(config('shop.sepay.mode')){
            'simulation'=>'SIMULATION · Chỉ dùng dữ liệu thử. Không chuyển tiền thật.',
            'live'=>'Quét VietQR hoặc chuyển theo mã đơn. Hệ thống tự kiểm tra giao dịch.',
            default=>'Dùng mã đơn làm nội dung chuyển khoản. Cửa hàng sẽ đối chiếu sao kê.',
        },true];
    }
    $selected = old('method','cod');
@endphp
<fieldset class="surface purchase-panel mt-4">
<legend><span>02</span> Phương thức thanh toán</legend>
@foreach($options as $method=>[$title,$icon,$detail,$enabled])
<label class="payment-choice">
<input type="radio" name="method" value="{{ $method }}" @disabled(!$enabled) @checked($selected===$method && $enabled) required>
<i class="fa-solid {{ $icon }}" aria-hidden="true"></i>
<span><strong>{{ $title }}</strong><small>{{ $detail }}</small></span>
</label>
@endforeach
</fieldset>
</div>
<div class="col-lg-5">
<section class="surface purchase-panel order-summary">
<h2>Tóm tắt đơn hàng <a href="{{ route('cart') }}">Sửa giỏ hàng</a></h2>
<ul class="list-unstyled mb-4">
@foreach($quote['lines'] as $line)
@php($sku = $line['sku'])
<li class="summary-item">
<img src="{{ $sku->product->imageUrl() }}" width="60" height="74" alt="">
<div><strong>{{ $sku->product->name }}</strong>
<small>{{ $sku->sku }} @foreach($sku->options as $key=>$value) · {{ $key }} {{ $value }} @endforeach</small>
<small>Số lượng {{ $line['quantity'] }}</small></div>
<b>{{ number_format($line['amount'],0,',','.') }} ₫</b>
</li>
@endforeach
</ul>
@include('parts.totals')
<button class="btn btn-primary w-100 py-3" type="submit">Xác nhận đặt hàng <i class="fa-solid fa-arrow-right ms-2"></i></button>
</section>
</div>
</form>
@endsection
