@extends('layout')
@section('title',$meta[0])
@section('body')
<a href="{{ route('admin.index',$section) }}">← {{ $meta[0] }}</a>
<h1 class="my-3">{{ $item?'Chỉnh sửa':'Thêm mới' }} {{ mb_strtolower($meta[0]) }}</h1>
<form method="post" enctype="multipart/form-data" class="surface p-4" action="{{ route('admin.edit',[$section,$item?->id ?? 'new']) }}">
@csrf
@if($section==='users')
<p><strong>{{ $item->name }}</strong> · {{ $item->email }}</p>
<div class="mb-3"><label for="role" class="form-label">Vai trò</label><select id="role" name="role" class="form-select"><option value="admin" @selected(old('role',$item->role)==='admin')>Admin kỹ thuật</option><option value="owner" @selected(old('role',$item->role)==='owner')>Chủ cửa hàng</option><option value="customer" @selected(old('role',$item->role)==='customer')>Khách hàng</option></select></div>
@elseif($section==='vouchers')
<div class="row g-3 mb-3">
@foreach(['code'=>['Mã voucher','text',true],'value'=>['Mức giảm','number',true],'minimum'=>['Đơn tối thiểu (₫)','number',true],'limit'=>['Giới hạn lượt dùng','number',false],'starts_at'=>['Bắt đầu','datetime-local',true],'ends_at'=>['Kết thúc','datetime-local',true]] as $key=>[$label,$type,$required])
@php
    $value=in_array($key,['starts_at','ends_at'])?($item?->{$key}?->format('Y-m-d\TH:i') ?? ($key==='starts_at'?now():now()->addMonth())->format('Y-m-d\TH:i')):($item?->{$key} ?? ($key==='minimum'?0:null));
@endphp
<div class="col-md-6"><label class="form-label" for="{{ $key }}">{{ $label }}</label><input id="{{ $key }}" type="{{ $type }}" name="{{ $key }}" value="{{ old($key,$value) }}" class="form-control" @required($required)></div>
@endforeach
<div class="col-md-6"><label for="type" class="form-label">Loại</label><select id="type" name="type" class="form-select"><option value="percent" @selected(old('type',$item?->type)==='percent')>Phần trăm</option><option value="fixed" @selected(old('type',$item?->type)==='fixed')>Số tiền cố định</option></select></div>
<div class="col-md-6"><label for="public" class="form-label">Công khai</label><select id="public" name="public" class="form-select"><option value="1" @selected(old('public',$item?->public ?? true))>Có</option><option value="0" @selected(!old('public',$item?->public ?? true))>Không</option></select></div>
</div>
@else
@php
    $field=in_array($section,['products','categories'])?'name':'title';
@endphp
<div class="row g-3 mb-3">
<div class="col-md-6"><label for="item-name" class="form-label">Tên / Tiêu đề</label><input id="item-name" name="{{ $field }}" class="form-control" required maxlength="150" value="{{ old($field,$item?->{$field}) }}"></div>
<div class="col-md-6"><label for="item-slug" class="form-label">Slug</label><input id="item-slug" name="slug" class="form-control" required maxlength="140" value="{{ old('slug',$item?->slug) }}" placeholder="vi-du-slug"></div>
</div>
@if(in_array($section,['categories','products']))
@php
    $field=$section==='products'?'category_id':'parent_id';
@endphp
<div class="mb-3"><label for="category" class="form-label">{{ $section==='products'?'Danh mục':'Danh mục cha' }}</label><select id="category" class="form-select" name="{{ $field }}" @required($section==='products')><option value="">{{ $section==='products'?'Chọn danh mục':'Danh mục gốc' }}</option>
@foreach($categories as $category) @if($section==='products'||(!$category->parent_id&&$category->id!==$item?->id))
<option value="{{ $category->id }}" @selected((int)old($field,$item?->{$field})===$category->id)>{{ $category->parent?$category->parent->name.' / ':'' }}{{ $category->name }}</option>@endif @endforeach
</select></div>
@endif
@if($section==='products')
<div class="mb-3"><label for="description" class="form-label">Mô tả</label><textarea id="description" class="form-control" name="description" rows="3" required>{{ old('description',$item?->description) }}</textarea></div>
<div class="row g-3 mb-3">@foreach(['variable'=>['Loại sản phẩm','Có biến thể','Sản phẩm đơn'],'featured'=>['Nổi bật','Có','Không']] as $key=>$values)
<div class="col-sm-6"><label for="{{ $key }}" class="form-label">{{ $values[0] }}</label><select id="{{ $key }}" class="form-select" name="{{ $key }}"><option value="0" @selected(!old($key,$item?->{$key}))>{{ $values[2] }}</option><option value="1" @selected(old($key,$item?->{$key}))>{{ $values[1] }}</option></select></div>
@endforeach</div>
<fieldset class="mb-4"><legend class="h5">Mã hàng và tồn kho</legend>
<p class="small text-secondary">Mã hàng (SKU) dùng để quản lý giá và tồn kho. Mỗi phiên bản có một mã riêng. Ví dụ, áo trắng cỡ M dùng mã <code>AO-TRANG-M</code> và thuộc tính <code>Màu=Trắng; Kích cỡ=M</code>. Với sản phẩm chỉ có một phiên bản, nhập một mã hàng và để trống thuộc tính.</p>
@php
    $rows=old('variants',$item?->skus->reject(fn($sku)=>$sku->option_key!==\App\Models\Sku::key($sku->options))->map(fn($sku)=>$sku->only(['id','sku','stock','price','original_price','active'])+['stock_before'=>$sku->stock,'options'=>collect($sku->options)->map(fn($value,$key)=>$key.'='.$value)->join('; ')])->values()->all() ?: [['active'=>1]]);
@endphp
<div id="variant-rows" data-next="{{ count($rows) }}">
@foreach($rows as $row) @include('admin.variant',['i'=>$loop->index]) @endforeach
</div>
<template id="variant-template">@include('admin.variant',['row'=>['active'=>1],'i'=>'__INDEX__'])</template>
<button type="button" class="btn btn-outline-primary" id="add-variant">Thêm mã hàng</button></fieldset>
<fieldset class="mb-4"><legend class="h5">Thư viện ảnh sản phẩm</legend><p class="small text-secondary">Ảnh có số thứ tự nhỏ nhất sẽ hiển thị đầu tiên.</p><div class="d-flex gap-3 flex-wrap">
@foreach($item?->images ?? [] as $image)<div class="border rounded p-2"><img src="{{ route('image',[$image->id,$image->updated_at->timestamp]) }}" class="admin-image mb-2" alt="Ảnh sản phẩm {{ $loop->iteration }}">
<label for="position-{{ $image->id }}" class="form-label small">Thứ tự</label><input id="position-{{ $image->id }}" class="form-control form-control-sm qty-input" type="number" min="0" name="positions[{{ $image->id }}]" value="{{ old('positions.'.$image->id,$image->position) }}">
<label class="form-check-label small mt-2"><input type="checkbox" name="delete_images[]" value="{{ $image->id }}"> Xóa ảnh</label></div>@endforeach
</div><label for="images" class="form-label mt-3">Thêm ảnh JPEG, PNG hoặc WebP (tối đa 2 MB/ảnh)</label><input class="form-control" type="file" id="images" name="images[]" accept="image/jpeg,image/png,image/webp" multiple></fieldset>
@endif
@if(isset(\App\Services\AdminCatalog::KINDS[$section]))
@if($section!=='pages')
<div class="row g-3 mb-3">
<div class="col-md-6"><label class="form-label" for="image-url">URL ảnh</label><input id="image-url" name="image" class="form-control" value="{{ old('image',$item?->image) }}"></div>
<div class="col-md-6"><label class="form-label" for="cover-upload">Hoặc tải ảnh lên</label><input id="cover-upload" type="file" name="cover_upload" accept="image/jpeg,image/png,image/webp" class="form-control"></div></div>
@endif
@if($section==='banners')
<div class="row g-3 mb-3">@foreach(['label'=>'Nhãn ưu đãi','link'=>'Liên kết','position'=>'Thứ tự'] as $key=>$label)<div class="col-md-4"><label class="form-label" for="{{ $key }}">{{ $label }}</label><input id="{{ $key }}" name="{{ $key }}" class="form-control" @if($key==='position') type="number" min="0" @endif value="{{ old($key,$item?->{$key}) }}"></div>@endforeach</div>
@else
<div class="mb-3"><label class="form-label" for="body">Nội dung HTML</label><textarea id="body" class="form-control" name="body" rows="8">{{ old('body',$item?->body) }}</textarea></div>
<div class="mb-3"><label class="form-label" for="published_at">Ngày giờ xuất bản</label><input id="published_at" class="form-control" type="datetime-local" name="published_at" value="{{ old('published_at',$item?->published_at?->format('Y-m-d\TH:i')) }}"></div>
@endif
@endif
@endif
<div class="mb-3"><label class="form-label" for="active">Trạng thái</label><select id="active" class="form-select" name="active"><option value="1" @selected(old('active',$item?->active ?? true))>Hoạt động</option><option value="0" @selected(!old('active',$item?->active ?? true))>Đã tắt</option></select></div>
<button class="btn btn-primary">Lưu thay đổi</button>
</form>
@endsection
