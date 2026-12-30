@extends('layout')
@php
    $title=['login'=>'Đăng nhập','register'=>'Đăng ký tài khoản','forgot'=>'Quên mật khẩu','reset'=>'Đặt lại mật khẩu','profile'=>'Tài khoản của tôi'][$mode];
@endphp
@section('title',$title)
@section('body')
<section class="surface account-card mx-auto p-4 p-md-5">
<h1 class="text-center mb-3">{{ $title }}</h1>
@if($mode==='forgot')<p class="text-secondary text-center">Nhập email để nhận liên kết đặt lại mật khẩu.</p>@endif
<form method="post" action="{{ route(['login'=>'login','register'=>'register','forgot'=>'password.email','reset'=>'password.update','profile'=>'profile'][$mode]) }}">
@csrf
@if($mode==='reset')<input type="hidden" name="token" value="{{ $token }}">@endif
@if(in_array($mode,['register','profile']))<div class="mb-3"><label class="form-label" for="name">Họ và tên</label><input class="form-control" name="name" id="name" required autocomplete="name" maxlength="100" value="{{ old('name',$mode==='profile'?auth()->user()->name:null) }}"></div>@endif
<div class="mb-3"><label class="form-label" for="email">Địa chỉ email</label><input class="form-control" type="email" name="email" id="email" required autocomplete="email" maxlength="255" value="{{ old('email',$mode==='profile'?auth()->user()->email:($email ?? '')) }}"></div>
@if(in_array($mode,['login','register','reset']))
<div class="mb-3"><div class="d-flex justify-content-between"><label class="form-label" for="password">Mật khẩu</label>@if($mode==='login')<a href="{{ route('password.request') }}" class="small">Quên mật khẩu?</a>@endif</div><input class="form-control" type="password" name="password" id="password" required autocomplete="{{ $mode==='login'?'current-password':'new-password' }}" @if($mode!=='login') minlength="8" maxlength="72" @endif></div>
@endif
@if(in_array($mode,['register','reset']))<div class="mb-3"><label class="form-label" for="password-confirm">Xác nhận mật khẩu</label><input class="form-control" type="password" name="password_confirmation" id="password-confirm" required minlength="8" autocomplete="new-password"></div>@endif
@if(in_array($mode,['register','profile']))
<div class="row g-3 mb-3">@foreach(['phone'=>'Điện thoại','address'=>'Địa chỉ'] as $key=>$label)<div class="col-sm-6"><label for="acc-{{ $key }}" class="form-label">{{ $label }}</label><input class="form-control" id="acc-{{ $key }}" name="{{ $key }}" value="{{ old($key,$mode==='profile'?auth()->user()->{$key}:null) }}"></div>@endforeach</div>
@endif
@if($mode==='login')<div class="form-check mb-3"><input type="checkbox" name="remember" value="1" class="form-check-input" id="remember"><label class="form-check-label" for="remember">Ghi nhớ đăng nhập</label></div>@endif
<button class="btn btn-primary w-100 py-2">{{ ['login'=>'Đăng nhập','register'=>'Đăng ký','forgot'=>'Gửi liên kết','reset'=>'Cập nhật mật khẩu','profile'=>'Lưu thay đổi'][$mode] }}</button>
</form>
@if($mode==='login')<p class="small text-center mb-0 mt-4">Chưa có tài khoản? <a href="{{ route('register') }}">Đăng ký ngay</a></p>
@elseif($mode!=='profile')<p class="small text-center mb-0 mt-4"><a href="{{ route('login') }}">Quay lại đăng nhập</a></p>
@else<p class="text-center mt-4 mb-0"><a href="{{ route('orders') }}">Xem lịch sử đơn hàng</a></p>@endif
</section>
@endsection
