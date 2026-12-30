@if(!$order->released_at && !in_array($order->status,['completed','cancelled'],true))
<div class="order-watch" data-watch="{{ route('orders.status',$order) }}" data-version="{{ $order->trackingVersion() }}"
    data-now="{{ now()->timestamp }}" data-until="{{ $order->awaitingPayment() ? $order->expires_at?->timestamp : '' }}">
    @if($order->awaitingPayment() && $order->expires_at)
    <span class="hold-clock"><i class="fa-regular fa-clock"></i> <span data-clock>Giữ hàng đến {{ $order->expires_at->format('H:i d/m') }}</span></span>
    @endif
    <span data-sync role="status">Trạng thái theo hệ thống</span>
    <a href="{{ route('orders.show',$order) }}" data-refresh><i class="fa-solid fa-rotate"></i> Cập nhật</a>
</div>
@endif
