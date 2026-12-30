@extends('layout')
@section('title','Sản phẩm')
@section('body')
<div class="row g-4">
<aside class="col-lg-3">
<button class="btn btn-outline-primary d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#catalog-filter"><i class="fa-solid fa-sliders"></i> Bộ lọc</button>
<div class="offcanvas-lg offcanvas-start" id="catalog-filter" aria-label="Bộ lọc sản phẩm">
<div class="offcanvas-header d-lg-none"><h2 class="h5 mb-0">Bộ lọc</h2><button class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#catalog-filter" aria-label="Đóng"></button></div>
<div class="offcanvas-body d-block">
<div class="surface p-3 mb-3"><h2 class="h6 text-dark mb-3"><i class="fa-solid fa-layer-group text-primary me-2"></i>Danh mục</h2>
@php
    $links=request()->only('q','min','max','sort');
@endphp
<a class="category-link {{ request('category')?'':'current' }}" href="{{ route('catalog',$links) }}">Tất cả sản phẩm</a>
@foreach($categories as $category)
<a class="category-link {{ request('category')===$category->slug?'current':'' }}" href="{{ route('catalog',$links+['category'=>$category->slug]) }}">{{ $category->name }}</a>
@foreach($category->children as $child)<a class="category-link ps-3 {{ request('category')===$child->slug?'current':'' }}" href="{{ route('catalog',$links+['category'=>$child->slug]) }}">{{ $child->name }}</a>@endforeach
@endforeach
</div>
<form action="{{ route('catalog') }}" class="surface p-3">
<h2 class="h6"><i class="fa-solid fa-sliders text-primary me-2"></i>Lọc sản phẩm</h2>
@if(request('category'))<input type="hidden" name="category" value="{{ request('category') }}">@endif
<label class="form-label mt-2" for="filter-q">Tên sản phẩm hoặc mã hàng</label><input class="form-control" id="filter-q" name="q" maxlength="100" value="{{ request('q') }}">
<label class="form-label mt-2" for="filter-min">Giá tối thiểu (₫)</label><input class="form-control" type="number" min="0" id="filter-min" name="min" value="{{ request('min') }}">
<label class="form-label mt-2" for="filter-max">Giá tối đa (₫)</label><input class="form-control" type="number" min="0" id="filter-max" name="max" value="{{ request('max') }}">
<label class="form-label mt-2" for="filter-sort">Sắp xếp</label><select class="form-select" id="filter-sort" name="sort">@foreach(['latest'=>'Mới nhất','low'=>'Giá tăng dần','high'=>'Giá giảm dần'] as $key=>$label)<option value="{{ $key }}" @selected(request('sort')===$key)>{{ $label }}</option>@endforeach</select>
<button class="btn btn-primary mt-3 w-100">Áp dụng</button><a class="btn btn-link w-100" href="{{ route('catalog') }}">Xóa bộ lọc</a>
</form></div></div>
</aside>
<section class="col-lg-9">
<div class="section-heading"><h1>Sản phẩm</h1><span class="text-secondary">{{ $products->total() }} sản phẩm</span></div>
<div class="row g-3 g-md-4">@forelse($products as $product)<div class="col-6 col-md-4">@include('parts.card')</div>@empty<div class="col"><p class="surface p-4">Không tìm thấy sản phẩm phù hợp.</p></div>@endforelse</div>
<div class="mt-4">{{ $products->links() }}</div>
</section>
</div>
@endsection
