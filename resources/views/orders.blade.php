@extends('layout')
@section('title','Đơn hàng của tôi')
@section('body')
<h1 class="purchase-title">Đơn hàng của tôi</h1>
@include('parts.orders-table',['admin'=>false])
@endsection
