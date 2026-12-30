<div class="surface table-responsive orders-list"><table class="table align-middle mb-0">
<thead><tr><th>Mã đơn</th>@if($admin)<th>Khách hàng</th>@endif<th>Ngày tạo</th><th>Tổng tiền</th><th>Phương thức</th><th>Thanh toán</th><th>Xử lý đơn</th></tr></thead>
<tbody>@forelse($orders as $order)<tr>
<td data-label="Mã đơn"><a class="fw-semibold" href="{{ route($admin?'admin.order':'orders.show',$order) }}">{{ $order->code }}</a></td>
@if($admin)<td data-label="Khách hàng">{{ $order->name }}<br><span class="text-secondary small">{{ $order->phone }}</span></td>@endif
<td data-label="Ngày tạo">{{ $order->created_at->format('d/m/Y H:i') }}</td><td data-label="Tổng tiền" class="price text-nowrap">{{ number_format($order->total,0,',','.') }} ₫</td><td data-label="Phương thức">{{ $order->paymentMethodLabel() }}</td>
<td data-label="Thanh toán"><span class="status-pill status-{{ $order->payment_status }}">{{ \App\Models\Order::PAYMENT[$order->payment_status] }}</span></td><td data-label="Xử lý đơn"><span class="status-pill status-{{ $order->status }}">{{ \App\Models\Order::STATES[$order->status] }}</span></td>
</tr>@empty<tr><td colspan="{{ $admin?7:6 }}" class="text-center py-4">Chưa có đơn hàng phù hợp.</td></tr>@endforelse</tbody></table></div>
<div class="mt-4">{{ $orders->links() }}</div>
