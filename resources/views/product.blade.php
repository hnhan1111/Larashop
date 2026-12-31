@extends('layout')
@section('title',$product->name)
@section('body')
<nav aria-label="Đường dẫn" class="detail-path"><a href="{{ route('catalog') }}">Sản phẩm</a> <i class="fa-solid fa-chevron-right" aria-hidden="true"></i> <a href="{{ route('catalog',['category'=>$product->category->slug]) }}">{{ $product->category->name }}</a></nav>
<div class="row g-4 g-xl-5 shop-detail">
<div class="col-md-6"><div class="detail-media">
@php
    $first=$product->images->first();
@endphp
<div class="detail-stage"><img id="main-image" class="main-product-image" src="{{ $first?route('image',[$first->id,$first->updated_at->timestamp]):asset('fashion/tee.webp') }}" alt="{{ $product->name }}" width="512" height="512">
@php
    $spinSlug = str_starts_with($product->slug,'ls-') ? substr($product->slug,3) : '';
    $spinAvailable = in_array($spinSlug,['rider','riviera','western','havana','pleat','base','straight'],true);
@endphp
@if($spinAvailable)
<div class="turntable-shell" data-turntable data-src="{{ asset('menswear/spin/'.$spinSlug.'.webp') }}" hidden>
<canvas aria-label="Ảnh xoay minh họa sản phẩm" tabindex="0"></canvas>
<div class="turntable-controls"><button type="button" data-spin-prev aria-label="Xoay trái">←</button><output data-spin-angle aria-live="polite">0°</output><button type="button" data-spin-next aria-label="Xoay phải">→</button><button type="button" data-spin-reset>Ảnh gốc</button></div>
<p class="small text-secondary mb-0">Kéo ngang hoặc dùng phím mũi tên. 40 góc minh họa (mặt sau và góc trung gian ước lượng), không phải bản quét 3D.</p><p data-spin-status role="status" class="small"></p>
</div>
<button type="button" class="btn btn-outline-primary spin-open" data-spin-open><i class="fa-solid fa-rotate me-2"></i> Xem sản phẩm 360°</button>
@endif
</div>@if($product->images->count()>1)<div class="gallery">@foreach($product->images as $image)
@php
    $url=route('image',[$image->id,$image->updated_at->timestamp]);
@endphp
<button type="button" data-gallery="{{ $url }}" aria-label="Xem ảnh {{ $loop->iteration }}" aria-pressed="{{ $loop->first?'true':'false' }}"><img src="{{ $url }}" alt="" width="58" height="58" loading="lazy"></button>
@endforeach</div>@endif
</div></div>
<div class="col-md-6"><div class="detail-copy">
<p class="category-label">{{ $product->category->name }}</p><h1 class="detail-title">{{ $product->name }}</h1>
@php
    $initial=$product->variable?null:$product->offers->first();
@endphp
<div class="d-flex flex-wrap gap-2 align-items-baseline detail-price" aria-live="polite"><strong class="price fs-4" data-price>{{ $initial?'': 'Từ ' }}{{ number_format($initial?->price ?? $product->offers->min('price'),0,',','.') }} ₫</strong><del class="text-secondary" data-original @if(!$initial || $initial->original_price<=$initial->price) hidden @endif>{{ $initial?number_format($initial->original_price,0,',','.').' ₫':'' }}</del></div>
@if(!auth()->check() || auth()->user()->can('purchase'))<form method="post" action="{{ route('cart.item') }}" id="buy-form" data-variants="{{ $product->offers->map->only(['id','sku','options','price','original_price','stock'])->toJson() }}" data-variable="{{ (int)$product->variable }}">
@csrf<input type="hidden" name="action" value="add"><input type="hidden" name="sku_id" value="{{ $initial?->id }}">
<div class="row g-3">
@foreach($options as $name=>$values)
<div class="col-6"><label class="form-label" for="option-{{ $loop->index }}">{{ $name }}</label><select required class="form-select" id="option-{{ $loop->index }}" data-option="{{ $name }}"><option value="">Chọn {{ mb_strtolower($name) }}</option>@foreach($values as $value)@php($inStock = $product->offers->contains(fn($offer) => $offer->stock > 0 && ($offer->options[$name] ?? null) === $value))<option value="{{ $value }}" @disabled(!$inStock)>{{ $value }}{{ $inStock ? '' : ' (Hết hàng)' }}</option>@endforeach</select></div>
@endforeach
<div class="col-5 col-lg-4"><label class="form-label" for="quantity">Số lượng</label><input class="form-control" id="quantity" name="quantity" type="number" value="1" min="1" max="{{ min(99,max(1,$initial?->stock ?? 1)) }}" required></div>
<div class="col d-flex flex-column justify-content-end small pb-1" aria-live="polite">
    <span data-item-code @if(!$initial) hidden @endif>Mã hàng: <span data-item-code-value>{{ $initial?->sku }}</span></span>
    <span data-stock class="text-secondary" aria-live="polite">{{ $initial?($initial->stock?'Còn '.$initial->stock.' sản phẩm':'Hết hàng'):'Chọn phiên bản để xem tình trạng hàng.' }}</span>
</div>
</div>
@if(!$product->offers->contains(fn($offer) => $offer->stock > 0))<div class="alert alert-warning mt-3" role="status">Sản phẩm hết hàng. Vui lòng chọn sản phẩm khác.</div>@endif<button type="submit" class="btn btn-primary w-100 mt-4 py-3" @disabled(!$initial?->stock)><i class="fa-solid fa-bag-shopping me-2" aria-hidden="true"></i> Thêm vào giỏ</button>
<p class="mt-2 mb-0" data-buy-message role="status"></p>
</form>@else<div class="alert alert-info mt-4">Tài khoản quản trị chỉ xem sản phẩm. Dùng tài khoản khách hàng để đặt hàng.</div>@endif
<hr class="my-4"><h2 class="h6">Mô tả sản phẩm</h2><div class="preserve-lines text-secondary">{{ $product->description }}</div>
</div></div></div>
@endsection
