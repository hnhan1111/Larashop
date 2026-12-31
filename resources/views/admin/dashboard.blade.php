@extends('layout')
@section('title','Tổng quan')
@section('body')
<h1>Tổng quan {{ auth()->user()->role === 'owner' ? 'cửa hàng' : 'quản trị' }}</h1><p class="small text-secondary">{{ auth()->user()->role === 'owner' ? 'Chủ cửa hàng · quản lý kinh doanh, hàng hóa, đơn và đối soát' : 'Admin kỹ thuật · quyền toàn hệ thống' }}</p>
<p class="text-secondary">Doanh thu theo ngày xác nhận thanh toán, đơn theo ngày tạo. Sản phẩm và khách hàng tính theo dữ liệu hiện tại.</p>
<form class="surface p-3 mb-4 row mx-0 g-3 align-items-end" id="stats-form" action="{{ route('admin.stats') }}">
<div class="col-md-4"><label class="form-label" for="stats-period">Khoảng thời gian</label><select class="form-select" id="stats-period" name="period">@foreach(['today'=>'Hôm nay','week'=>'Tuần này','month'=>'Tháng này','year'=>'Năm nay','custom'=>'Tùy chọn'] as $key=>$value)<option value="{{ $key }}" @selected($key==='month')>{{ $value }}</option>@endforeach</select></div>
<div class="col-md"><label class="form-label" for="stats-from">Từ ngày</label><input class="form-control" id="stats-from" type="date" name="from"></div>
<div class="col-md"><label class="form-label" for="stats-to">Đến ngày</label><input class="form-control" id="stats-to" type="date" name="to"></div>
<div class="col-auto"><button class="btn btn-primary">Áp dụng</button></div>
</form>
<p id="stats-message" role="status"></p>
<div class="row g-3 mb-4">
@foreach(['revenue'=>['Doanh thu','wallet'],'orders'=>['Đơn hàng','receipt'],'products'=>['Sản phẩm','shirt'],'customers'=>['Khách hàng','users']] as $key=>$values)
<div class="col-6 col-xl-3"><div class="surface kpi p-3"><span class="text-secondary small">{{ $values[0] }}</span><i class="fa-solid fa-{{ $values[1] }}"></i><strong data-kpi="{{ $key }}">—</strong></div></div>
@endforeach
</div>
<div class="row g-4">
@foreach(['income'=>['Doanh thu theo ngày',8],'statuses'=>['Trạng thái đơn hàng',4],'volume'=>['Đơn hàng theo ngày',8],'categories'=>['Sản phẩm theo danh mục',4]] as $key=>$values)
<div class="col-xl-{{ $values[1] }}"><div class="surface p-4"><h2 class="h6 mb-3">{{ $values[0] }}</h2><div class="chart-box"><canvas id="chart-{{ $key }}" role="img" aria-label="{{ $values[0] }}"></canvas></div><details class="mt-3"><summary class="small">Xem bảng dữ liệu</summary><div id="series-{{ $key }}" class="table-responsive chart-data"></div></details></div></div>
@endforeach
</div>
@endsection
