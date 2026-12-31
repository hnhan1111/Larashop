@extends('layout')
@section('title','Kiểm tra hệ thống')
@section('body')
<h1>Kiểm tra hệ thống</h1>
<p class="text-secondary">Admin kỹ thuật · kiểm tra trạng thái ứng dụng hiện tại. Không hiển thị mật khẩu, khóa API hoặc log nhạy cảm.</p>
<div class="row g-3 mb-4">
@foreach([
 ['Ứng dụng Laravel','Đang phản hồi'],
 ['Kết nối cơ sở dữ liệu',$database?'Kết nối được':'Không truy cập được'],
 ['Bảng giao dịch ngân hàng',$bankEventTable?'Có bảng':'Chưa xác nhận'],
 ['VNPay',$vnpayConfigured?'Đã có cấu hình':'Chưa cấu hình'],
 ['SePay',$sepayMode === 'disabled' ? 'Đang tắt' : 'Chế độ '.($sepayMode ?? 'không rõ')],
 ['SKU đang hết hàng',$outOfStock ?? 'Không rõ'],
 ['Đơn chờ thanh toán',$pending ?? 'Không rõ']
] as [$label,$value])
<div class="col-md-6 col-xl-4"><div class="surface p-3 h-100"><div class="small text-secondary">{{ $label }}</div><strong>{{ $value }}</strong></div></div>
@endforeach
</div>
<div class="surface p-4"><h2 class="h5">Tài khoản theo vai trò</h2>
@foreach(['admin'=>'Admin kỹ thuật','owner'=>'Chủ cửa hàng','customer'=>'Khách hàng'] as $key=>$label)
<div class="d-flex justify-content-between border-bottom py-2"><span>{{ $label }}</span><strong>{{ $database ? ($roleCounts[$key] ?? 0) : 'Không rõ' }}</strong></div>
@endforeach
<a href="{{ route('admin.index','users') }}" class="btn btn-outline-primary mt-3">Quản lý tài khoản</a>
<a href="{{ route('admin.settings') }}" class="btn btn-outline-primary mt-3">Cấu hình</a></div>
<p class="small text-secondary mt-3">Trạng thái cấu hình không xác nhận kết nối nhà cung cấp, giao dịch thành công hoặc lịch chạy scheduler trên VPS.</p>
@endsection
