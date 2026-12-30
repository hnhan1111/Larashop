<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('title', 'Thời trang mỗi ngày') · {{ $siteName }}</title>
@vite('resources/js/app.js')
</head>
<body>
<a class="visually-hidden-focusable position-absolute bg-white p-2 z-3" href="#main">Đến nội dung chính</a>
@if(request()->routeIs('admin.*'))
<div class="admin-shell">
<aside class="offcanvas-lg offcanvas-start admin-nav" id="admin-nav" aria-label="Điều hướng quản trị">
<div class="offcanvas-header d-lg-none"><strong>{{ $siteName }}</strong><button class="btn-close btn-close-white" data-bs-dismiss="offcanvas" data-bs-target="#admin-nav" aria-label="Đóng"></button></div>
<a href="{{ route('admin.home') }}" class="brand d-none d-lg-flex"><i class="fa-solid fa-bag-shopping"></i> {{ $siteName }}</a>
<nav class="p-3 d-grid gap-1">
<a class="{{ request()->routeIs('admin.home')?'selected':'' }}" href="{{ route('admin.home') }}"><i class="fa-solid fa-chart-line"></i> Tổng quan</a>
<a class="{{ request()->routeIs('admin.order*')?'selected':'' }}" href="{{ route('admin.orders') }}"><i class="fa-solid fa-receipt"></i> Đơn hàng</a>
@foreach(\App\Services\AdminCatalog::SECTIONS as $key=>$entry)
<a class="{{ request()->route('section')===$key?'selected':'' }}" href="{{ route('admin.index',$key) }}"><i class="fa-solid fa-{{ $entry[3] }}"></i> {{ $entry[0] }}</a>
@endforeach
<a class="{{ request()->routeIs('admin.settings')?'selected':'' }}" href="{{ route('admin.settings') }}"><i class="fa-solid fa-gear"></i> Cấu hình</a>
<a href="{{ route('home') }}"><i class="fa-solid fa-arrow-up-right-from-square"></i> Đến cửa hàng</a>
</nav>
</aside>
<div class="admin-body">
<header class="admin-header"><button class="btn btn-outline-primary d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#admin-nav" aria-label="Mở menu"><i class="fa-solid fa-bars"></i></button><span class="ms-auto"><i class="fa-regular fa-circle-user me-2"></i>{{ auth()->user()->name }}</span></header>
@else
<header class="site-header">
<nav class="navbar navbar-expand-lg container-xl py-3" aria-label="Điều hướng chính">
<a href="{{ route('home') }}" class="brand me-lg-4"><i class="fa-solid fa-bag-shopping"></i> {{ $siteName }}</a>
<button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#site-nav" aria-controls="site-nav" aria-expanded="false" aria-label="Mở menu"><span class="navbar-toggler-icon"></span></button>
<div id="site-nav" class="collapse navbar-collapse gap-3">
<div class="navbar-nav me-auto">
@foreach(['home'=>'Trang chủ','catalog'=>'Sản phẩm','promotions'=>'Khuyến mãi','news'=>'Tin tức'] as $key=>$label)
<a class="nav-link {{ request()->routeIs($key)?'active':'' }}" href="{{ route($key) }}">{{ $label }}</a>
@endforeach
</div>
<form class="search" action="{{ route('catalog') }}"><label class="visually-hidden" for="nav-search">Tìm sản phẩm</label><input id="nav-search" name="q" value="{{ request()->routeIs('catalog')?request('q'):'' }}" placeholder="Tìm sản phẩm…" maxlength="100"><button type="submit" aria-label="Tìm kiếm"><i class="fa-solid fa-magnifying-glass"></i></button></form>
<a class="btn btn-light position-relative" href="{{ route('cart') }}" aria-label="Giỏ hàng"><i class="fa-solid fa-cart-shopping"></i><span class="cart-count" data-cart-count>{{ array_sum((auth()->user()?->cart ?? session('cart',[]))['items'] ?? []) }}</span></a>
@auth
<div class="dropdown"><button class="btn btn-outline-primary dropdown-toggle" type="button" data-bs-toggle="dropdown"><i class="fa-regular fa-user me-1"></i>{{ auth()->user()->name }}</button>
<div class="dropdown-menu dropdown-menu-end"><a class="dropdown-item" href="{{ route('profile') }}">Tài khoản</a><a class="dropdown-item" href="{{ route('orders') }}">Đơn hàng</a>@can('administer')<a class="dropdown-item" href="{{ route('admin.home') }}">Quản trị</a>@endcan
<form method="post" action="{{ route('logout') }}">@csrf<button class="dropdown-item">Đăng xuất</button></form></div></div>
@else
<div class="d-flex gap-2"><a class="btn btn-outline-primary" href="{{ route('login') }}">Đăng nhập</a><a class="btn btn-primary" href="{{ route('register') }}">Đăng ký</a></div>
@endauth
</div>
</nav>
</header>
@endif
<main id="main" class="{{ request()->routeIs('admin.*')?'admin-main':'container-xl py-4 pb-5' }}">
@if(session('notice'))<div class="alert alert-success" role="status">{{ session('notice') }}</div>@endif
@if($errors->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@yield('body')
</main>
@if(request()->routeIs('admin.*'))
</div></div>
@else
<footer class="site-footer mt-auto"><div class="container-xl py-5 d-flex flex-wrap justify-content-between gap-4">
<div><a href="{{ route('home') }}" class="brand text-white"><i class="fa-solid fa-bag-shopping"></i> {{ $siteName }}</a><p class="mt-2 mb-0">Thời trang cho mọi ngày.</p></div>
<div class="d-flex flex-wrap gap-4"><a href="{{ route('page','gioi-thieu') }}">Giới thiệu</a><a href="{{ route('page','lien-he') }}">Liên hệ</a><a href="{{ route('page','dieu-khoan-dich-vu') }}">Điều khoản dịch vụ</a>
@php
    $hotline=\App\Models\Setting::getValue('hotline');
@endphp
@if($hotline)<a href="tel:{{ preg_replace('/[^0-9+]/','',$hotline) }}"><i class="fa-solid fa-phone"></i> {{ $hotline }}</a>@endif</div>
</div></footer>
<button class="chat-launch btn btn-primary shadow" data-bs-toggle="offcanvas" data-bs-target="#chat-panel" aria-label="Mở trợ lý tư vấn"><i class="fa-regular fa-comment-dots"></i></button>
<div class="offcanvas offcanvas-end" id="chat-panel" aria-labelledby="chat-title">
<div class="offcanvas-header"><h2 class="h5 offcanvas-title" id="chat-title">Trợ lý mua sắm</h2><button class="btn-close" data-bs-dismiss="offcanvas" aria-label="Đóng"></button></div>
<div class="offcanvas-body d-flex flex-column gap-3"><p>Bạn đang tìm mẫu nào?</p><div id="chat-log" class="flex-grow-1 overflow-auto" role="log"></div>
<form id="chat-form" action="{{ route('chat') }}" class="d-flex gap-2">
<label class="visually-hidden" for="chat-message">Câu hỏi</label><input id="chat-message" name="message" class="form-control" required maxlength="350" placeholder="Ví dụ: Áo mặc đi làm…"><button class="btn btn-primary">Gửi</button>
</form><a href="{{ route('catalog') }}">Tìm trong danh mục sản phẩm</a></div>
</div>
@endif
</body></html>
