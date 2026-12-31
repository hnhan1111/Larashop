@extends('layout')
@section('title',$meta[0])
@section('body')
<div class="section-heading"><h1><i class="fa-solid fa-{{ $meta[3] }} text-primary me-2"></i>{{ $meta[0] }}</h1>@if($section!=='users')<a class="btn btn-primary" href="{{ route('admin.edit',[$section,'new']) }}"><i class="fa-solid fa-plus me-1"></i> Thêm mới</a>@endif</div>
<form class="surface p-3 mb-4 row g-2 mx-0">
<div class="col-md-5"><label class="visually-hidden" for="q">Tìm kiếm</label><input class="form-control" id="q" name="q" value="{{ request('q') }}" placeholder="Tìm {{ mb_strtolower($meta[0]) }}…"></div>
<div class="col-md-3"><label class="visually-hidden" for="state">Lọc theo trạng thái</label><select class="form-select" id="state" name="state"><option value="">Mọi trạng thái</option><option value="1" @selected(request('state')==='1')>Hoạt động</option><option value="0" @selected(request('state')==='0')>Đã tắt</option></select></div>
<div class="col-auto"><button class="btn btn-primary">Tìm</button></div></form>
<div class="surface table-responsive"><table class="table align-middle mb-0">
<thead><tr><th>{{ $meta[0] }}</th>
@foreach(match($section){'products'=>['Danh mục','Giá gốc / Giá bán','Tồn kho'],'categories'=>['Slug','Danh mục cha'],'users'=>['Email','Vai trò'],'vouchers'=>['Mức giảm','Đã dùng','Hạn dùng'],'banners'=>['Nhãn','Thứ tự'],default=>['Slug','Ngày xuất bản']} as $column)<th>{{ $column }}</th>@endforeach
<th>Trạng thái</th><th class="text-end">Thao tác</th></tr></thead>
<tbody>@forelse($items as $item)
<tr><td><div class="d-flex align-items-center gap-2">
@if($section==='products')<img src="{{ $item->imageUrl() }}" alt="" loading="lazy" class="admin-thumb">@elseif($item->image)<img src="{{ str_starts_with($item->image,'/')?asset(ltrim($item->image,'/')):$item->image }}" alt="" loading="lazy" class="admin-thumb">@endif
<div><strong>{{ $item->{$meta[2]} }}</strong>@if($section==='products' && $item->skus->isNotEmpty())<div class="small text-secondary">Mã hàng: {{ $item->skus->pluck('sku')->take(3)->join(', ') }}</div>@endif</div></div></td>
@switch($section)
@case('products')<td>{{ $item->category->name }}</td><td class="text-nowrap">{{ number_format($item->skus->min('original_price') ?? 0,0,',','.') }} ₫ / <span class="price">{{ number_format($item->skus->min('price') ?? 0,0,',','.') }} ₫</span></td><td>{{ $item->skus->where('active',true)->sum('stock') }} @if($item->skus->where('active',true)->sum('stock')===0)<span class="badge text-bg-warning">Hết hàng</span>@endif</td>@break
@case('categories')<td><code>{{ $item->slug }}</code></td><td>{{ $item->parent?->name ?? '—' }}</td>@break
@case('users')<td>{{ $item->email }}</td><td>{{ match($item->role){'admin'=>'Admin kỹ thuật','owner'=>'Chủ cửa hàng',default=>'Khách hàng'} }}</td>@break
@case('vouchers')<td>{{ $item->type==='percent'?$item->value.'%':number_format($item->value,0,',','.').' ₫' }}</td><td>{{ $item->used }} / {{ $item->limit ?? '∞' }}</td><td>{{ $item->ends_at->format('d/m/Y H:i') }}</td>@break
@case('banners')<td>{{ $item->label }}</td><td>{{ $item->position }}</td>@break
@default<td><code>{{ $item->slug }}</code></td><td>{{ $item->published_at?->format('d/m/Y H:i') ?? '—' }}</td>
@endswitch
<td><span class="status-pill status-{{ $item->active?'paid':'closed' }}">{{ $item->active?'Hoạt động':'Đã tắt' }}</span></td>
<td><div class="d-flex justify-content-end gap-2"><a class="btn btn-sm btn-outline-primary" href="{{ route('admin.edit',[$section,$item->id]) }}">Sửa</a>
@if($section!=='users')<form method="post" action="{{ route('admin.edit',[$section,$item->id]) }}" data-confirm="Xóa mục này?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Xóa</button></form>@endif
</div></td></tr>
@empty<tr><td colspan="6" class="text-center py-4">Chưa có dữ liệu phù hợp.</td></tr>@endforelse
</tbody></table></div><div class="mt-4">{{ $items->links() }}</div>
@endsection
