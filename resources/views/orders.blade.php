@extends('layout')
@section('title','Đơn hàng của tôi')
@section('body')
<h1 class="mb-4">Đơn hàng của tôi</h1>
@include('parts.orders-table',['admin'=>false])
@endsection
