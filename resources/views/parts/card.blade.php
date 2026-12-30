@php
    $sale = !$product->variable && $product->offers_min_original_price > $product->offers_min_price;
    $price = $product->matching_price ?? $product->offers_min_price;
@endphp
<article class="product-card shop-tile h-100">
    <a class="product-photo" href="{{ route('product',$product->slug) }}">
        <img src="{{ $product->imageUrl() }}" alt="{{ $product->name }}" loading="lazy" width="512" height="512">
        @if(!$product->offers_max_stock)
            <span class="shop-flag">Hết hàng</span>
        @elseif($sale)
            <span class="shop-flag shop-discount">−{{ round(100 * (1 - $price / $product->offers_min_original_price)) }}%</span>
        @endif
        <span class="tile-arrow" aria-hidden="true"><i class="fa-solid fa-arrow-right"></i></span>
    </a>
    <div class="shop-tile-copy">
        <a class="category-label" href="{{ route('catalog',['category'=>$product->category->slug]) }}">{{ $product->category->name }}</a>
        <h3><a href="{{ route('product',$product->slug) }}">{{ $product->name }}</a></h3>
        <p class="price">
            <span>@if($product->variable)<small>Từ </small>@endif{{ number_format($price,0,',','.') }} ₫</span>
            @if($sale)<del>{{ number_format($product->offers_min_original_price,0,',','.') }} ₫</del>@endif
        </p>
    </div>
</article>
