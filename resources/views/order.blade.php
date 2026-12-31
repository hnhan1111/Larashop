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
@forelse($order->payments->reject(fn($p)=>!$admin && $p->result==='reversed') as $payment)
<tr>
    <td data-label="Mã giao dịch">{{ $payment->payload['bank_reference'] ?? $payment->transaction_no ?? '—' }}</td>
    <td data-label="Loại">{{ \App\Services\Reconciliation::RESULTS[$payment->result] ?? $payment->result }}</td>
    <td data-label="Số tiền" class="text-nowrap">{{ $payment->result==='refund'?'−':'' }}{{ number_format($payment->amount,0,',','.') }} ₫</td>
    @if($admin)<td data-label="Ghi chú" class="small">{{ $payment->note ?? '—' }}</td>@endif
    <td data-label="Thời điểm">{{ $payment->payload['transferred_at'] ?? $payment->created_at->format('d/m/Y H:i:s') }}</td>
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
@php($summary=$rec->totals($order))
<p class="small mb-2">Đã nhận <strong>{{ $vnd($summary['received']) }}</strong> · Đã hoàn <strong>{{ $vnd($summary['refunded']) }}</strong></p>
@if($order->payment_status==='paid')<p class="alert alert-success">Đã thanh toán đủ. Cảm ơn bạn!</p>@endif
@if(($order->bank_transfer['mode']??'')==='simulation')<p class="badge text-bg-warning">SIMULATION · Không chuyển tiền thật</p>@endif
@if($order->payment_status==='partial')
<div class="alert alert-warning small">Thanh toán thiếu <strong>{{ $vnd($rec->shortfall($order)) }}</strong>.
@if($admin)Thu thêm, miễn phần thiếu nhỏ hoặc hủy đơn và hoàn tiền.
@elseif($order->bank_transfer) Bạn có thể chuyển khoản bổ sung với cùng nội dung chuyển khoản bên dưới.
@else Vui lòng liên hệ cửa hàng để thanh toán phần còn thiếu hoặc hủy đơn và nhận hoàn tiền.
@endif
</div>
@endif
@if($order->payment_status==='overpaid')<div class="alert alert-info small">Đã nhận thừa <strong>{{ $vnd($rec->refundable($order)) }}</strong>. @if($admin)Cần hoàn lại cho khách.@else Cửa hàng đang đối soát phần thừa. Bạn không cần chuyển thêm.@endif</div>@endif
@if($order->payment_status==='review'&&!$admin)<div class="alert alert-info small">Đơn đã hủy hoặc hết hạn nhưng cửa hàng đã nhận <strong>{{ $vnd($order->paid_amount) }}</strong>. Số tiền này sẽ được hoàn lại cho bạn.</div>@endif
@if($order->bank_transfer && ($admin || ($order->bank_transfer===app(\App\Services\Checkout::class)->bankAccount() && $order->awaitingPayment() && $order->expires_at?->isFuture())))
<section class="transfer-box" @unless($admin) data-before-expiry @endunless>
    <h3 class="h6">SePay · Thông tin chuyển khoản</h3>
    @unless($admin)
    @if($qrUrl=app(\App\Services\BankWebhook::class)->qrUrl($order))
    <div class="text-center my-3">
    @if(str_starts_with($qrUrl,'SIMULATION|'))
    <canvas data-demo-qr="{{ $qrUrl }}" class="img-fluid" aria-label="QR mô phỏng"></canvas>
    @else
    <img data-qr class="img-fluid" width="240" height="240" src="{{ $qrUrl }}" alt="VietQR đơn {{ $order->code }}" referrerpolicy="no-referrer">
    @endif
    <p hidden data-qr-error class="small text-danger">Không tải được QR. Hãy nhập thông tin bên dưới.</p>
    </div>
    @endif
    @endunless
    <dl class="small mb-2">
    <dt>Ngân hàng</dt><dd>{{ $order->bank_transfer['bank'] }}</dd>
    <dt>Chủ tài khoản</dt><dd>{{ $order->bank_transfer['holder'] }}</dd>
    @foreach(['Số tài khoản'=>$order->bank_transfer['account'],'Nội dung chuyển khoản'=>$order->code,'Số tiền cần chuyển'=>$rec->shortfall($order)] as $label=>$value)
    <dt>{{ $label }}</dt><dd class="d-flex flex-wrap gap-2 align-items-center"><strong>{{ $loop->last?$vnd($value):$value }}</strong>
    @unless($admin)<button class="btn btn-sm btn-outline-primary" type="button" data-copy="{{ $value }}" aria-label="Sao chép {{ $label }}">Sao chép</button>@endunless</dd>
    @endforeach
    <dt>Giữ hàng đến</dt><dd>{{ $order->expires_at?->format('H:i d/m/Y') }}</dd>
    </dl>
    <span role="status" id="copy-status"></span>
    <p class="small mb-0">Có thể chuyển trực tiếp. Ghi đúng một mã đơn, kể cả khi chuyển bổ sung. Chỉ giao dịch đã xác minh mới được ghi có.</p>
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
@if($admin && ($refundDue=$rec->refundable($order))>0)
<form method="post" action="{{ route('admin.refund',$order) }}" class="border rounded p-3 my-3">@csrf
<h3 class="h6">Yêu cầu hoàn {{ $vnd($refundDue) }}</h3>
<input type="hidden" name="action" value="propose"><input type="hidden" name="amount" value="{{ $refundDue }}">
<label>Lý do hoàn<input class="form-control" name="note" required minlength="5" maxlength="500"></label>
<button class="btn btn-primary mt-2">Lập phiếu hoàn</button>
<a href="{{ route('admin.finance') }}">Tra cứu phiếu</a>
</form>
@endif
@if($admin && ($vnpayReviews->isNotEmpty() || ($order->bank_transfer && !isset($order->bank_transfer['mode']) && config('shop.sepay.mode')==='disabled') || in_array($order->payment_status,['partial'],true) || ($order->method==='cod' && $order->awaitingPayment())))
@php($canReceive=!$order->bank_transfer&&!$order->released_at&&($order->payment_status==='partial'||($order->method==='cod'&&$order->awaitingPayment())))
@php($refundable=$rec->refundable($order))
@php($short=$rec->shortfall($order))
<form method="post" action="{{ route('admin.reconcile',$order) }}" class="border rounded p-3 mb-3">@csrf
<h3 class="h6">Đối soát thanh toán</h3>
<label for="rec-action" class="form-label small">Hành động</label>
<select required id="rec-action" class="form-select form-select-sm" name="action"><option value="">Chọn</option>
@if($vnpayReviews->isNotEmpty())<option value="review_vnpay" @selected(old('action')==='review_vnpay')>Xác nhận đã đối chiếu giao dịch VNPay</option>@endif
@if($order->bank_transfer && !isset($order->bank_transfer['mode']) && config('shop.sepay.mode')==='disabled')<option value="bank_receive" @selected(old('action')==='bank_receive')>Ghi nhận khoản tiền trên sao kê</option>@endif
@if($canReceive)<option value="receive">Ghi nhận thu tiền (thực nhận)</option>@endif
@if($order->payment_status==='partial'&&$short>0)<option value="waive">Miễn phần thiếu {{ $vnd($short) }} (tối đa {{ $vnd(config('shop.max_waive')) }})</option>@endif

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
@if($order->bank_transfer && !isset($order->bank_transfer['mode']) && config('shop.sepay.mode')==='disabled')
<label for="rec-reference" class="form-label small mt-2">Mã giao dịch trên sao kê (khi ghi nhận chuyển khoản)</label>
<input id="rec-reference" class="form-control form-control-sm" name="reference" maxlength="100" value="{{ old('reference') }}">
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
