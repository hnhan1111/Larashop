@extends('layout')
@section('body')
@if($banners->isNotEmpty())
<section id="banners" class="carousel slide lookbook" aria-label="Bộ sưu tập" data-bs-interval="false">
<div class="carousel-inner">
@foreach($banners as $banner)
<div class="carousel-item {{ $loop->first ? 'active' : '' }}">
<div class="lookbook-panel {{ $banner->image ? '' : 'lookbook-text' }}">
@if($banner->image)
<img class="lookbook-photo" src="{{ str_starts_with($banner->image,'/') ? asset(ltrim($banner->image,'/')) : $banner->image }}" alt="" @if($loop->first) fetchpriority="high" @else loading="lazy" @endif>
@endif
<div class="lookbook-copy">
@if($banner->label)<span class="lookbook-tag">{{ $banner->label }}</span>@endif
<h1>{{ $banner->title }}</h1><p>Định hình phong cách của riêng bạn.</p>
<a class="btn btn-primary" href="{{ $banner->link ? (str_starts_with($banner->link,'/') ? url($banner->link) : $banner->link) : route('catalog') }}">Khám phá bộ sưu tập <i aria-hidden="true" class="fa-solid fa-arrow-right"></i></a>
</div>
@if($banners->count() > 1)
<div class="lookbook-counter" aria-hidden="true">{{ sprintf('%02d', $loop->iteration) }} <span><i style="width:{{ 100 * $loop->iteration / $banners->count() }}%"></i></span> {{ sprintf('%02d', $banners->count()) }}</div>
@endif
</div></div>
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
<section class="featured-products" id="home-catalog">
<div class="shop-heading editorial-heading"><div><p class="overline"><span></span> MỚI VỀ / NEW ARRIVALS</p><h2>Sản phẩm nổi bật</h2></div><a class="browse-all" href="{{ route('catalog') }}">Xem tất cả <i class="fa-solid fa-arrow-up-right-from-square ms-1"></i></a></div>
@if($categories->isNotEmpty())
<nav class="departments" aria-label="Danh mục"><a class="active" href="{{ route('catalog') }}">Tất cả</a>
@foreach($categories as $category)<a href="{{ route('catalog',['category'=>$category->slug]) }}">{{ $category->name }}</a>@endforeach
</nav>
@endif
<div class="row g-3 g-lg-4">
@forelse($products as $product)
<div class="col-6 col-md-4 col-xl-3">@include('parts.card')</div>
@empty
<div class="col"><p class="surface p-4">Sản phẩm nổi bật sẽ xuất hiện tại đây.</p></div>
@endforelse
</div></section>
@if($banners->count()>1)
<section class="collection-section" aria-label="Bộ sưu tập">
<div class="shop-heading editorial-heading"><div><p class="overline"><span></span> FIND YOUR STYLE</p><h2>Khám phá bộ sưu tập</h2></div></div>
<div class="collection-grid">
@foreach($banners->skip(1)->take(2) as $banner)
<a href="{{ $banner->link ? (str_starts_with($banner->link,'/') ? url($banner->link) : $banner->link) : route('catalog') }}" class="collection-tile">
@if($banner->image)<img src="{{ str_starts_with($banner->image,'/') ? asset(ltrim($banner->image,'/')) : $banner->image }}" alt="" loading="lazy">@endif
<span>{{ $banner->title }}</span><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
</a>
@endforeach
</div></section>
@endif
<div class="service-rail" aria-label="Dịch vụ cửa hàng">
<div><i class="fa-solid fa-box-open"></i><strong>Danh mục đa dạng</strong><small>Chọn màu và kích cỡ</small></div>
<div><i class="fa-solid fa-shield-halved"></i><strong>Thanh toán an toàn</strong><small>COD / SePay khi được cấu hình</small></div>
<div><i class="fa-solid fa-receipt"></i><strong>Theo dõi đơn hàng</strong><small>Trạng thái cập nhật từ máy chủ</small></div>
</div>
@endsection
