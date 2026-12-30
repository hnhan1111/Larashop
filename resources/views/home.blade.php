@extends('layout')
@section('body')
@if($banners->isNotEmpty())
<section id="banners" class="carousel slide lookbook" aria-label="Bộ sưu tập">
    <div class="carousel-inner">
        @foreach($banners as $banner)
        <div class="carousel-item {{ $loop->first ? 'active' : '' }}">
            <div class="lookbook-panel {{ $banner->image ? '' : 'lookbook-text' }}">
                @if($banner->image)
                <img class="lookbook-photo" src="{{ str_starts_with($banner->image,'/') ? asset(ltrim($banner->image,'/')) : $banner->image }}"
                    alt="" width="512" height="512" @if($loop->first) fetchpriority="high" @else loading="lazy" @endif>
                @endif
                <div class="lookbook-copy">
                    @if($banner->label)<span class="lookbook-tag">{{ $banner->label }}</span>@endif
                    <h1>{{ $banner->title }}</h1>
                    <a class="btn btn-primary" href="{{ $banner->link ? (str_starts_with($banner->link,'/') ? url($banner->link) : $banner->link) : route('catalog') }}">
                        Khám phá ngay <i aria-hidden="true" class="fa-solid fa-arrow-right"></i>
                    </a>
                </div>
                @if($banners->count() > 1)
                <div class="lookbook-counter" aria-hidden="true">
                    {{ sprintf('%02d', $loop->iteration) }}
                    <span><i style="width:{{ 100 * $loop->iteration / $loop->count }}%"></i></span>
                    {{ sprintf('%02d', $loop->count) }}
                </div>
                @endif
            </div>
        </div>
        @endforeach
    </div>
    @if($banners->count()>1)
    <div class="lookbook-controls">
        <button type="button" data-bs-target="#banners" data-bs-slide="prev" aria-label="Bộ sưu tập trước"><i class="fa-solid fa-arrow-left"></i></button>
        <button type="button" data-bs-target="#banners" data-bs-slide="next" aria-label="Bộ sưu tập sau"><i class="fa-solid fa-arrow-right"></i></button>
    </div>
    @endif
</section>
@else
<section class="title-band"><h1>{{ $siteName }}</h1><a href="{{ route('catalog') }}" class="btn btn-primary">Xem sản phẩm</a></section>
@endif
@if($categories->isNotEmpty())
<nav class="departments" aria-label="Danh mục">
    @foreach($categories as $category)
    <a href="{{ route('catalog',['category'=>$category->slug]) }}">{{ $category->name }}<i aria-hidden="true" class="fa-solid fa-arrow-up"></i></a>
    @endforeach
</nav>
@endif
<section class="featured-products">
    <div class="shop-heading">
        <h2>Sản phẩm nổi bật</h2>
        <a href="{{ route('catalog') }}">Xem tất cả <i class="fa-solid fa-arrow-right ms-1" aria-hidden="true"></i></a>
    </div>
    <div class="row g-3 g-lg-4 {{ $products->count()===5?'row-cols-xl-5':'' }}">
        @forelse($products as $product)
        <div class="col-6 col-lg-3">@include('parts.card')</div>
        @empty
        <div class="col"><p class="surface p-4">Sản phẩm nổi bật sẽ xuất hiện tại đây.</p></div>
        @endforelse
    </div>
</section>
@endsection
