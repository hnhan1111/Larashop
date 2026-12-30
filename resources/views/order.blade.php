@extends('layout')
@section('title',$order->code)
@section('body')
<a href="{{ route($admin?'admin.orders':'orders') }}">← Danh sách đơn hàng</a>
<div class="order-head">
<h1>Đơn {{ $order->code }}</h1>
<span>Đặt lúc {{ $order->created_at->format('H:i · d/m/Y') }}</span>
</div>
@unless($admin)
@include('parts.tracking')
@endunless
@if($order->status!=='cancelled')
@php($step=array_search($order->status,['pending','processing','shipping','completed'],true))
<ol class="order-progress" aria-label="Tiến độ đơn hàng">
@foreach(['Tiếp nhận','Xử lý','Đang giao','Hoàn thành'] as $label)
<li @class(['reached'=>$loop->index<=$step]) @if($loop->index===$step) aria-current="step" @endif><i class="fa-solid {{ $loop->index<$step?'fa-check':'fa-circle' }}"></i>{{ $label }}</li>
@endforeach
</ol>
@endif
<div class="row g-4">
<div class="col-lg-7 order-lg-first order-last order-content"><div class="surface p-4"><h2 class="h5">Sản phẩm đã đặt</h2><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Sản phẩm</th><th>SL</th><th>Đơn giá</th><th>Giảm</th></tr></thead><tbody>
@foreach($order->items as $item)
<tr><td data-label="Sản phẩm">{{ $item->name }}<br><small class="text-secondary">Mã hàng: {{ $item->sku }} @foreach($item->options as $key=>$value) · {{ $key }} {{ $value }} @endforeach</small></td><td data-label="Số lượng">{{ $item->quantity }}</td><td data-label="Đơn giá" class="text-nowrap">{{ number_format($item->price,0,',','.') }} ₫</td><td data-label="Giảm" class="text-nowrap">{{ number_format($item->discount,0,',','.') }} ₫</td></tr>
@endforeach
</tbody></table></div></div>
<div class="surface p-4 mt-4"><h2 class="h5">Giao hàng</h2><p class="mb-1">{{ $order->name }} · {{ $order->phone }}</p><p class="mb-1">{{ $order->address }}</p><p class="mb-0 preserve-lines">{{ $order->note }}</p></div>
<div class="surface p-4 mt-4" id="payments">
<h2 class="h5">Lịch sử thanh toán</h2>
<div class="table-responsive"><table class="table mb-0">
<thead><tr><th>Mã giao dịch</th><th>Loại</th><th>Số tiền</th>@if($admin)<th>Ghi chú</th>@endif<th>Thời điểm</th></tr></thead>
<tbody>
@forelse($order->payments as $payment)
<tr>
    <td data-label="Mã giao dịch">{{ $payment->payload['bank_reference'] ?? $payment->transaction_no ?? '—' }}</td>
    <td data-label="Loại">{{ \App\Services\Reconciliation::RESULTS[$payment->result] ?? $payment->result }}</td>
    <td data-label="Số tiền" class="text-nowrap">{{ $payment->result==='refund'?'−':'' }}{{ number_format($payment->amount,0,',','.') }} ₫</td>
    @if($admin)<td data-label="Ghi chú" class="small">{{ $payment->note ?? '—' }}</td>@endif
    <td data-label="Thời điểm">{{ $payment->created_at->format('d/m/Y H:i:s') }}</td>
</tr>
@empty<tr><td colspan="{{ $admin ? 5 : 4 }}">Chưa có giao dịch.</td></tr>
@endforelse
</tbody></table></div>
</div>
</div>
<div class="col-lg-5"><section class="surface p-4 order-panel">
<h2 class="h5">Tóm tắt đơn hàng</h2>
<p class="mb-2"><span class="status-pill status-{{ $order->status }}">{{ \App\Models\Order::STATES[$order->status] }}</span></p>
<p>{{ $order->paymentMethodLabel() }} · <span class="status-pill status-{{ $order->payment_status }}">{{ \App\Models\Order::PAYMENT[$order->payment_status] }}</span></p>
@if($order->voucher_code)<p class="small">Voucher <strong>{{ $order->voucher_code }}</strong></p>@endif
@include('parts.totals',['quote'=>$order->only(['subtotal','discount','shipping','total'])])
@php($vnd=fn($n)=>number_format(abs($n),0,',','.').' ₫')
@php($rec=app(\App\Services\Reconciliation::class))
@php($vnpayReviews=$order->method==='vnpay' ? $order->unreviewedVnpayPayments()->get(['id','transaction_no','amount']) : collect())
@if($vnpayReviews->isNotEmpty())
<p class="alert alert-warning small">Số tiền VNPay báo về khác tổng đơn. Cửa hàng cần đối soát trước khi giao hàng.</p>
@endif
@if($order->paid_amount>0)<p class="small mb-2">Đã nhận: <strong>{{ $vnd($order->paid_amount) }}</strong></p>@endif
@if($order->payment_status==='partial')
<div class="alert alert-warning small">Thanh toán thiếu <strong>{{ $vnd($rec->shortfall($order)) }}</strong>.
@if($admin)Thu thêm, miễn phần thiếu nhỏ hoặc hủy đơn và hoàn tiền.
@elseif($order->bank_transfer) Bạn có thể chuyển khoản bổ sung với cùng nội dung chuyển khoản bên dưới.
@else Vui lòng liên hệ cửa hàng để thanh toán phần còn thiếu hoặc hủy đơn và nhận hoàn tiền.
@endif
</div>
@endif
@if($order->payment_status==='overpaid')<div class="alert alert-info small">Đã nhận thừa <strong>{{ $vnd($rec->refundable($order)) }}</strong>. @if($admin)Cần hoàn lại cho khách.@else Cửa hàng sẽ hoàn lại phần thừa cho bạn.@endif</div>@endif
@if($order->payment_status==='review'&&!$admin)<div class="alert alert-info small">Đơn đã hủy hoặc hết hạn nhưng cửa hàng đã nhận <strong>{{ $vnd($order->paid_amount) }}</strong>. Số tiền này sẽ được hoàn lại cho bạn.</div>@endif
@if($canSwitchToBank ?? false)
<form data-before-expiry method="post" action="{{ route('orders.bank', $order) }}" class="border rounded p-3 mb-3">
    @csrf
    <p class="small mb-2">Nếu QR VNPay lỗi, bạn có thể dùng tài khoản ngân hàng của cửa hàng để thanh toán đơn này. Nếu tài khoản đã bị trừ tiền, hãy chờ xác nhận trước khi thanh toán lần nữa.</p>
    <button class="btn btn-outline-primary btn-sm">Chuyển sang chuyển khoản ngân hàng</button>
</form>
@endif
@if($order->bank_transfer && ($admin || $order->payment_status === 'partial' || ($order->awaitingPayment() && $order->expires_at?->isFuture())))
<section class="transfer-box" @unless($admin) data-before-expiry @endunless>
    <h3 class="h6">Thông tin chuyển khoản</h3>
    <dl class="small mb-2">
        <dt>Ngân hàng</dt><dd>{{ $order->bank_transfer['bank'] }}</dd>
        <dt>Chủ tài khoản</dt><dd>{{ $order->bank_transfer['holder'] }}</dd>
        <dt>Số tài khoản</dt><dd><strong>{{ $order->bank_transfer['account'] }}</strong></dd>
        <dt>Nội dung chuyển khoản</dt><dd><strong id="transfer-memo">{{ $order->code }}</strong>
        @unless($admin)
        <button type="button" class="btn btn-sm btn-outline-primary ms-1" id="copy-memo">Sao chép</button>
        <span role="status" id="copy-status"></span>
        <script>
            document.getElementById('copy-memo').addEventListener('click', async () => {
                const status = document.getElementById('copy-status');
                try {
                    await navigator.clipboard.writeText(document.getElementById('transfer-memo').textContent);
                    status.textContent = 'Đã sao chép';
                } catch {
                    status.textContent = 'Hãy chọn và sao chép mã đơn thủ công.';
                }
            });
        </script>
        @endunless
        </dd>
        @if(!$admin)
        <dt>Số tiền cần chuyển</dt><dd><strong>{{ $vnd($rec->shortfall($order)) }}</strong></dd>
        @if($order->awaitingPayment())
        <dt>Giữ hàng đến</dt><dd>{{ $order->expires_at->format('H:i d/m/Y') }}</dd>
        @endif
        @endif
    </dl>
    @if(($order->bank_transfer['mode'] ?? null) === 'simulation')
        <p class="alert alert-warning small">SIMULATION · Dữ liệu thử nghiệm. Không chuyển tiền thật.</p>
    @endif
    @unless($admin)
        @if($qrUrl = app(\App\Services\BankWebhook::class)->qrUrl($order))
            <img data-qr class="img-fluid mx-auto mb-2" width="280" src="{{ $qrUrl }}" alt="VietQR chuyển khoản đơn {{ $order->code }}" referrerpolicy="no-referrer">
            <p hidden data-qr-error role="alert" class="small text-danger">Không tải được VietQR. Bạn có thể nhập thông tin chuyển khoản bên trên.</p>
        @endif
        <p class="small mb-0">Kiểm tra người nhận, số tiền và mã đơn trước khi chuyển. @if(config('shop.sepay.mode')==='disabled')Cửa hàng sẽ xác nhận sau khi đối chiếu sao kê.@else Đơn chỉ được cập nhật sau khi xác minh giao dịch.@endif</p>
    @endunless
</section>
@endif
@if(!$admin && $order->bank_transfer && $order->awaitingPayment() && $order->expires_at?->lte(now()))
<div class="alert alert-warning small">Đã hết thời gian giữ hàng. Nếu đã chuyển khoản, vui lòng liên hệ cửa hàng và cung cấp mã giao dịch.</div>
@endif
@if($admin && $order->canCancelPaid())
<details class="border rounded p-3 mb-3">
    <summary>Hủy đơn đã thu tiền</summary>
    <p class="small mt-2">Hủy sẽ trả kho, trả lượt dùng voucher và chuyển {{ $vnd($order->paid_amount) }} sang chờ hoàn. Hệ thống không chuyển tiền.</p>
    <form method="post" action="{{ route('admin.update-order', $order) }}">
        @csrf
        <input type="hidden" name="action" value="cancel_paid">
        <label class="form-label" for="cancel-reason">Lý do hủy</label>
        <input required minlength="3" maxlength="500" class="form-control" name="reason" id="cancel-reason">
        <button class="btn btn-outline-danger mt-2">Hủy và chuyển sang chờ hoàn tiền</button>
    </form>
</details>
@endif
@if($admin && $order->settlement_note)
    <p class="small">{{ $order->settlement_note }}</p>
@endif
@if($admin && ($vnpayReviews->isNotEmpty() || ($order->bank_transfer && config('shop.sepay.mode')==='disabled') || in_array($order->payment_status,['partial','overpaid','review'],true) || ($order->method==='cod' && $order->awaitingPayment())))
@php($canReceive=!$order->bank_transfer&&!$order->released_at&&($order->payment_status==='partial'||($order->method==='cod'&&$order->awaitingPayment())))
@php($refundable=$rec->refundable($order))
@php($short=$rec->shortfall($order))
<form method="post" action="{{ route('admin.reconcile',$order) }}" class="border rounded p-3 mb-3">@csrf
<h3 class="h6">Đối soát thanh toán</h3>
<label for="rec-action" class="form-label small">Hành động</label>
<select required id="rec-action" class="form-select form-select-sm" name="action"><option value="">Chọn</option>
@if($vnpayReviews->isNotEmpty())<option value="review_vnpay" @selected(old('action')==='review_vnpay')>Xác nhận đã đối chiếu giao dịch VNPay</option>@endif
@if($order->bank_transfer && config('shop.sepay.mode')==='disabled')<option value="bank_receive" @selected(old('action')==='bank_receive')>Ghi nhận khoản tiền trên sao kê</option>@endif
@if($canReceive)<option value="receive">Ghi nhận thu tiền (thực nhận)</option>@endif
@if($order->payment_status==='partial'&&$short>0)<option value="waive">Miễn phần thiếu {{ $vnd($short) }} (tối đa {{ $vnd(config('shop.max_waive')) }})</option>@endif
@if($refundable>0)<option value="refund">Đã hoàn {{ $vnd($refundable) }} cho khách</option>@endif
</select>
@if($vnpayReviews->isNotEmpty())
<label for="rec-payment" class="form-label small mt-2">Giao dịch VNPay cần xác nhận</label>
<select id="rec-payment" class="form-select form-select-sm" name="payment_id">
    <option value="">Chọn giao dịch</option>
    @foreach($vnpayReviews as $payment)
    <option value="{{ $payment->id }}" @selected((string)old('payment_id')===(string)$payment->id)>{{ $payment->transaction_no }} · {{ $vnd($payment->amount) }}</option>
    @endforeach
</select>
@endif
<label for="rec-amount" class="form-label small mt-2">Số tiền thực nhận (₫, chỉ khi ghi nhận thu tiền)</label>
<input id="rec-amount" class="form-control form-control-sm" type="number" name="amount" min="1" step="1" value="{{ old('amount',$short?:'') }}">
@if($order->bank_transfer && config('shop.sepay.mode')==='disabled')
<label for="rec-reference" class="form-label small mt-2">Mã giao dịch trên sao kê (khi ghi nhận chuyển khoản)</label>
<input id="rec-reference" class="form-control form-control-sm" name="reference" maxlength="100" value="{{ old('reference') }}">
@endif
@if($refundable > 0 && $order->released_at && $order->settlement_note)
<p class="small mt-2">Chỉ ghi nhận sau khi đã hoàn tiền bên ngoài và kiểm tra chứng từ.</p>
<label for="refund-reference" class="form-label small">Mã chứng từ hoàn tiền</label>
<input id="refund-reference" class="form-control form-control-sm" name="refund_reference" maxlength="100">
<label for="refunded-amount" class="form-label small">Số tiền đã hoàn (₫)</label>
<input id="refunded-amount" class="form-control form-control-sm" type="number" name="refunded_amount" min="1" step="1">
@endif
<label for="rec-note" class="form-label small mt-2">Ghi chú</label>
<input id="rec-note" class="form-control form-control-sm" name="note" maxlength="500" value="{{ old('note') }}">
<button class="btn btn-outline-primary btn-sm mt-3">Lưu đối soát</button></form>
@endif
@if($admin)
<form method="post" action="{{ route('admin.order',$order) }}">@csrf<label for="order-action" class="form-label">Thao tác</label>
<select required id="order-action" class="form-select" name="action"><option value="">Chọn thao tác</option>
@foreach($order->nextStatuses() as $key)
@if($key === 'cancelled' ? !$order->settled() : $order->canAdvancePaymentTo($key))
<option value="{{ $key }}">{{ \App\Models\Order::STATES[$key] }}</option>@endif
@endforeach
@if($order->method==='cod'&&$order->payment_status==='pending'&&$order->status!=='cancelled')<option value="cod_paid">Xác nhận đã thu COD</option>@endif
</select><button class="btn btn-primary mt-3">Cập nhật</button></form>
@endif
</section></div>
</div>
@endsection
