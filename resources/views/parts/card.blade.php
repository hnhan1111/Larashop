@php
    $sale = !$product->variable && $product->offers_min_original_price > $product->offers_min_price;
    $price = $product->matching_price ?? $product->offers_min_price;
    $demoAsset = str_starts_with($product->slug,'ls-') ? substr($product->slug,3) : '';
    $look = in_array($demoAsset,['rider','riviera','western','havana'],true) ? asset('menswear/'.$demoAsset.'-look.webp') : null;
    $spin = in_array($demoAsset,['rider','riviera','western','havana','pleat','base','straight'],true);
@endphp
<article class="product-card shop-tile h-100" data-fashion-card data-name="{{ $product->name }}" data-price="{{ number_format($price,0,',','.') }} ₫" data-url="{{ route('product',$product->slug) }}" data-photo="{{ $product->imageUrl() }}" data-slug="{{ $product->slug }}">
<div class="fashion-card-media">
<a class="product-photo" href="{{ route('product',$product->slug) }}">
<img src="{{ $product->imageUrl() }}" alt="{{ $product->name }}" class="primary-photo" loading="lazy" width="400" height="480">
@if($look)<img src="{{ $look }}" alt="" class="alternate-photo" loading="lazy" width="400" height="480">@endif
@if(!$product->offers_max_stock)<span class="shop-flag">Hết hàng</span>
@elseif($sale)<span class="shop-flag shop-discount">−{{ round(100 * (1 - $price / $product->offers_min_original_price)) }}%</span>
@elseif($spin)<span class="shop-flag spin-flag"><i class="fa-solid fa-rotate"></i> 360°</span>@endif
</a>
<button type="button" class="fashion-fave" data-fashion-fave aria-label="Thêm {{ $product->name }} vào yêu thích" aria-pressed="false"><i class="fa-regular fa-heart"></i></button>
<button type="button" class="fashion-quick" data-fashion-quick>Xem nhanh <i class="fa-solid fa-arrow-right"></i></button>
</div>
<div class="shop-tile-copy"><a class="category-label" href="{{ route('catalog',['category'=>$product->category->slug]) }}">{{ $product->category->name }}</a><h3><a href="{{ route('product',$product->slug) }}">{{ $product->name }}</a></h3><p class="price"><span>@if($product->variable)<small>Từ </small>@endif{{ number_format($price,0,',','.') }} ₫</span>@if($sale)<del>{{ number_format($product->offers_min_original_price,0,',','.') }} ₫</del>@endif</p></div>
</article>
