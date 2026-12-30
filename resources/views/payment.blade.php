@extends('layout')
@section('title','Kết quả thanh toán')
@section('body')
<div class="surface account-card mx-auto p-5 text-center"><h1 class="h3">Kết quả thanh toán</h1><p>{{ $message }}</p>
@if($order)@include('parts.tracking')@endif
<a class="btn btn-primary" href="{{ $order?route('orders.show',$order):route('home') }}">{{ $order?'Xem đơn hàng':'Về trang chủ' }}</a></div>
@endsection
