@extends('layout')
@section('title','Sản phẩm')
@section('body')
@php
    $links = request()->only('q','min','max','sort');
    $filters = array_filter(request()->only('category','q','min','max'), fn($value) => filled($value));
    $selection = $categories->concat($categories->flatMap(fn($entry) => $entry->children))->firstWhere('slug', request('category'));
@endphp
<div class="shop-heading catalog-title">
    <h1>{{ $selection?->name ?? 'Sản phẩm' }}</h1>
    <span>{{ $products->total() }} sản phẩm</span>
</div>
<div class="row g-4 shop-catalog">
    <aside class="col-lg-3">
        <button type="button" class="btn btn-outline-primary d-lg-none w-100" data-bs-toggle="offcanvas" data-bs-target="#catalog-filter" aria-controls="catalog-filter">
            <i class="fa-solid fa-sliders me-2" aria-hidden="true"></i>Bộ lọc và sắp xếp @if($filters)({{ count($filters) }})@endif
        </button>
        <div class="offcanvas-lg offcanvas-start" id="catalog-filter" tabindex="-1" aria-label="Bộ lọc sản phẩm">
            <div class="offcanvas-header d-lg-none">
                <h2 class="h5 mb-0">Bộ lọc và sắp xếp</h2>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#catalog-filter" aria-label="Đóng"></button>
            </div>
            <div class="offcanvas-body d-block">
                <nav class="catalog-nav" aria-label="Danh mục">
                    <h2>Danh mục</h2>
                    <a class="category-link" @if(!request('category')) aria-current="page" @endif href="{{ route('catalog',$links) }}">Tất cả sản phẩm</a>
                    @foreach($categories as $category)
                    <a class="category-link" @if(request('category')===$category->slug) aria-current="page" @endif href="{{ route('catalog',$links+['category'=>$category->slug]) }}">{{ $category->name }}</a>
                    @foreach($category->children as $child)
                    <a class="category-link catalog-child" @if(request('category')===$child->slug) aria-current="page" @endif href="{{ route('catalog',$links+['category'=>$child->slug]) }}">{{ $child->name }}</a>
                    @endforeach
                    @endforeach
                </nav>
                <form action="{{ route('catalog') }}" class="catalog-form">
                    @if(request('category'))<input type="hidden" name="category" value="{{ request('category') }}">@endif
                    <label for="filter-sort">Sắp xếp</label>
                    <select class="form-select" id="filter-sort" name="sort">
                        @foreach(['latest'=>'Mới nhất','low'=>'Giá tăng dần','high'=>'Giá giảm dần'] as $key=>$label)
                        <option value="{{ $key }}" @selected(request('sort')===$key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <label for="filter-q">Tên sản phẩm hoặc mã hàng</label>
                    <input type="search" class="form-control" id="filter-q" name="q" maxlength="100" value="{{ request('q') }}">
                    <fieldset>
                        <legend>Khoảng giá (₫)</legend>
                        <div class="row g-2">
                            @foreach(['min'=>'Từ','max'=>'Đến'] as $key=>$label)
                            <div class="col-6">
                                <label class="visually-hidden" for="filter-{{ $key }}">{{ $label }} (₫)</label>
                                <input class="form-control" type="number" inputmode="numeric" min="0" max="1000000000" id="filter-{{ $key }}" name="{{ $key }}" placeholder="{{ $label }}" value="{{ request($key) }}">
                            </div>
                            @endforeach
                        </div>
                    </fieldset>
                    <button class="btn btn-primary mt-3 w-100">Áp dụng</button>
                    <a class="btn btn-link w-100" href="{{ route('catalog') }}">Xóa bộ lọc</a>
                </form>
            </div>
        </div>
    </aside>
    <section class="col-lg-9" aria-label="Kết quả tìm kiếm">
        @if($filters)
        <div class="active-filters">
            @foreach($filters as $key=>$value)
            @php
                $label = match($key) {
                    'category' => $selection?->name ?? $value,
                    'min' => 'Từ '.number_format($value,0,',','.').' ₫',
                    'max' => 'Đến '.number_format($value,0,',','.').' ₫',
                    default => '“'.$value.'”',
                };
            @endphp
            <a href="{{ route('catalog',request()->except($key,'page')) }}" aria-label="Bỏ lọc {{ $label }}">{{ $label }} <i class="fa-solid fa-xmark" aria-hidden="true"></i></a>
            @endforeach
        </div>
        @endif
        <div class="row g-3 g-md-4">
            @forelse($products as $product)
            <div class="col-6 col-md-4">@include('parts.card')</div>
            @empty
            <div class="col text-center py-5">
                <p>Không tìm thấy sản phẩm phù hợp.</p>
                <a href="{{ route('catalog') }}" class="btn btn-outline-primary">Xem tất cả sản phẩm</a>
            </div>
            @endforelse
        </div>
        <div class="mt-4">{{ $products->links() }}</div>
    </section>
</div>
@endsection
