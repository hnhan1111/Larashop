@extends('layout')
@section('title','Tin tức')
@section('body')
<section class="title-band news-band"><h1>Tin tức & xu hướng</h1><p class="mb-0">Gợi ý phối đồ và câu chuyện thời trang từ cửa hàng.</p></section>
<div class="row g-4 mt-2">@forelse($posts as $post)
<div class="col-md-6 col-lg-4"><article class="product-card h-100">
@if($post->image)<a href="{{ route('article',$post->slug) }}"><img class="news-image" src="{{ str_starts_with($post->image,'/')?asset(ltrim($post->image,'/')):$post->image }}" alt="" loading="lazy"></a>@endif
<div class="p-4"><time class="small text-secondary">{{ ($post->published_at ?? $post->created_at)->format('d/m/Y') }}</time><h2 class="h5 mt-2"><a href="{{ route('article',$post->slug) }}">{{ $post->title }}</a></h2><p>{{ \Illuminate\Support\Str::limit(html_entity_decode(strip_tags($post->body)),135) }}</p><a class="btn btn-outline-primary" href="{{ route('article',$post->slug) }}">Đọc thêm</a></div>
</article></div>
@empty<div class="col"><p class="surface p-4">Chưa có bài viết được xuất bản.</p></div>@endforelse</div>
<div class="mt-4">{{ $posts->links() }}</div>
@endsection
