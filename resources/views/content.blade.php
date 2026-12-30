@extends('layout')
@section('title',$post->title)
@section('body')
<article class="surface p-4 p-md-5 content-article mx-auto">
@if($post->kind==='article')<a href="{{ route('news') }}" class="small">← Tin tức</a>@endif
<h1 class="mt-2">{{ $post->title }}</h1>
@if($post->image)<img class="news-image rounded mb-4" src="{{ str_starts_with($post->image,'/')?asset(ltrim($post->image,'/')):$post->image }}" alt="">@endif
{!! $post->body !!}
@if($post->kind==='page' && $post->slug==='lien-he')
@php
    $hotline=\App\Models\Setting::getValue('hotline');
@endphp
@php
    $maps=\App\Models\Setting::getValue('maps');
@endphp
@php
    $zalo=\App\Models\Setting::getValue('zalo');
@endphp
<div class="d-flex flex-wrap gap-3">
@if($hotline)<a class="btn btn-outline-primary" href="tel:{{ preg_replace('/[^0-9+]/','',$hotline) }}">Hotline {{ $hotline }}</a>@endif
@if($maps)<a class="btn btn-outline-primary" rel="noopener" href="{{ $maps }}">Mở Google Maps</a>@endif
@if($zalo)<a class="btn btn-primary" rel="noopener" href="{{ $zalo }}">Liên hệ Zalo</a>@endif
</div>
@if($maps && parse_url($maps,PHP_URL_HOST)==='www.google.com' && parse_url($maps,PHP_URL_PATH)==='/maps/embed')<iframe class="w-100 mt-4 rounded" height="320" loading="lazy" title="Vị trí cửa hàng" src="{{ $maps }}"></iframe>@endif
@endif
</article>
@endsection
