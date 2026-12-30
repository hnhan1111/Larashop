<dl class="totals mb-3">
@foreach(['subtotal'=>'Tạm tính','discount'=>'Giảm giá','shipping'=>'Phí vận chuyển','total'=>'Tổng thanh toán'] as $key=>$label)
<div><dt>{{ $label }}</dt><dd>{{ $key==='discount'&&$quote[$key]?'-':'' }}{{ number_format($quote[$key],0,',','.') }} ₫</dd></div>
@endforeach
</dl>
