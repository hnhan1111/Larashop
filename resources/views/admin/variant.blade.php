<div class="row g-2 p-3 rounded border mb-3" data-variant-row>
@if(!empty($row['id']))<input type="hidden" name="variants[{{ $i }}][id]" value="{{ $row['id'] }}"><input type="hidden" name="variants[{{ $i }}][stock_before]" value="{{ $row['stock_before'] ?? $row['stock'] }}">@endif
@foreach(['sku'=>['Mã hàng','text',true],'options'=>['Thuộc tính','text',false],'original_price'=>['Giá gốc','number',true],'price'=>['Giá bán','number',true],'stock'=>['Tồn kho','number',true]] as $field=>$spec)
<div class="{{ $field==='options'?'col-lg-4':'col-6 col-lg' }}"><label for="v-{{ $i }}-{{ $field }}" class="form-label small">{{ $spec[0] }}</label><input id="v-{{ $i }}-{{ $field }}" name="variants[{{ $i }}][{{ $field }}]" class="form-control" type="{{ $spec[1] }}" value="{{ $row[$field] ?? '' }}" @required($spec[2]) @if($spec[1]==='number') min="{{ $field==='stock'?0:1 }}" @endif></div>
@endforeach
<div class="col-6 col-lg-2"><label for="v-{{ $i }}-active" class="form-label small">Trạng thái</label><select id="v-{{ $i }}-active" name="variants[{{ $i }}][active]" class="form-select"><option value="1" @selected($row['active'])>Đang bán</option><option value="0" @selected(!$row['active'])>Đã tắt</option></select></div>
<div class="col-auto align-self-end"><button type="button" class="btn btn-outline-danger" data-remove-variant aria-label="Bỏ dòng mã hàng"><i class="fa-solid fa-trash"></i></button></div>
</div>
