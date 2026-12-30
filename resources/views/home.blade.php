@extends('layout')
@section('body')
@if($banners->isNotEmpty())
<section id="banners" class="carousel slide hero" aria-label="Bộ sưu tập">
<div class="carousel-inner">
@foreach($banners as $banner)
<div class="carousel-item {{ $loop->first?'active':'' }}">
<div class="hero-card">
@if($banner->image)<img src="{{ str_starts_with($banner->image,'/')?asset(ltrim($banner->image,'/')):$banner->image }}" alt="" @if(!$loop->first) loading="lazy" @endif>@endif
<div class="hero-copy">
@if($banner->label)<span class="hero-label">{{ $banner->label }}</span>@endif
<h1>{{ $banner->title }}</h1>
<a class="btn btn-primary btn-lg" href="{{ $banner->link?(str_starts_with($banner->link,'/')?url($banner->link):$banner->link):route('catalog') }}">Khám phá ngay <i class="fa-solid fa-arrow-right ms-2"></i></a>
</div></div>
</div>
@endforeach
</div>
@if($banners->count()>1)
<div class="hero-controls"><button type="button" data-bs-target="#banners" data-bs-slide="prev" aria-label="Slide trước"><i class="fa-solid fa-chevron-left"></i></button><button type="button" data-bs-target="#banners" data-bs-slide="next" aria-label="Slide sau"><i class="fa-solid fa-chevron-right"></i></button></div>
@endif
</section>
@else
<section class="title-band"><h1>{{ $siteName }}</h1><a href="{{ route('catalog') }}" class="btn btn-primary">Xem sản phẩm</a></section>
@endif
@if($categories->isNotEmpty())
<section class="mt-4 d-flex gap-2 flex-wrap" aria-label="Danh mục">
@foreach($categories as $category)<a class="category-chip" href="{{ route('catalog',['category'=>$category->slug]) }}">{{ $category->name }} <i class="fa-solid fa-arrow-up-right-from-square"></i></a>@endforeach
</section>
@endif
<section class="mt-5">
<div class="section-heading"><h2>Sản phẩm nổi bật</h2><a href="{{ route('catalog') }}">Xem tất cả <i class="fa-solid fa-arrow-right ms-1"></i></a></div>
<div class="row g-3 g-lg-4">@forelse($products as $product)<div class="col-6 col-lg-3">@include('parts.card')</div>@empty<div class="col"><p class="surface p-4">Sản phẩm nổi bật sẽ xuất hiện tại đây.</p></div>@endforelse</div>
</section>
@endsection
