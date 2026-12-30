<article class="product-card h-100">
<a class="product-photo" href="{{ route('product',$product->slug) }}"><img src="{{ $product->imageUrl() }}" alt="{{ $product->name }}" loading="lazy" width="512" height="512"></a>
<div class="p-3 d-flex flex-column flex-grow-1">
<a class="category-label" href="{{ route('catalog',['category'=>$product->category->slug]) }}">{{ $product->category->name }}</a>
<h3 class="h6 mt-2"><a href="{{ route('product',$product->slug) }}">{{ $product->name }}</a></h3>
<p class="price mb-1 mt-auto">@if($product->variable)<span class="text-secondary small">Từ </span>@endif{{ number_format($product->matching_price ?? $product->offers_min_price,0,',','.') }} ₫ @if(!$product->variable && $product->offers_min_original_price>$product->offers_min_price)<del class="text-secondary small fw-normal">{{ number_format($product->offers_min_original_price,0,',','.') }} ₫</del>@endif</p>
@if(!$product->offers_max_stock)<span class="text-secondary small">Hết hàng</span>@endif
</div>
</article>
