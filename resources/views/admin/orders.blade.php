@extends('layout')
@section('title','Quản lý đơn hàng')
@section('body')
<h1>Đơn hàng</h1>
<div class="d-flex flex-wrap gap-3 mb-2"><a href="{{ route('admin.transactions') }}">Lịch sử giao dịch</a><a href="{{ route('admin.bank') }}">Đối soát ngân hàng</a></div><p class="text-secondary">Theo dõi giao hàng và thanh toán của khách.</p>
<form class="surface p-3 mb-4 row g-2 mx-0">
<div class="col-md-3"><select class="form-select" aria-label="Thanh toán" name="payment"><option value="">Mọi thanh toán</option>@foreach(\App\Models\Order::PAYMENT as $key=>$label)<option value="{{ $key }}" @selected(request('payment')===$key)>{{ $label }}</option>@endforeach</select></div><div class="col-md-3"><label class="visually-hidden" for="order-search">Tìm đơn hàng</label><input id="order-search" class="form-control" name="q" value="{{ request('q') }}" placeholder="Mã đơn, tên, điện thoại hoặc email"></div>
<div class="col-md-3"><label class="visually-hidden" for="order-state">Trạng thái</label><select id="order-state" class="form-select" name="status"><option value="">Mọi trạng thái</option>@foreach(\App\Models\Order::STATES as $value=>$label)<option value="{{ $value }}" @selected(request('status')===$value)>{{ $label }}</option>@endforeach</select></div>
<div class="col-auto"><button class="btn btn-primary">Tìm</button></div></form>
@include('parts.orders-table',['admin'=>true])
@endsection
