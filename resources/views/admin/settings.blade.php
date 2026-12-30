@extends('layout')
@section('title','Cấu hình')
@section('body')
<h1>Cấu hình hệ thống</h1>
<form method="post" class="surface p-4 mt-4 form-wrap" action="{{ route('admin.settings') }}">@csrf
@foreach(['site_name'=>'Tên website','hotline'=>'Hotline','maps'=>'Google Maps (HTTPS)','zalo'=>'Zalo Link (HTTPS)'] as $key=>$label)
<div class="mb-3"><label for="setting-{{ $key }}" class="form-label">{{ $label }}</label><input class="form-control" id="setting-{{ $key }}" name="{{ $key }}" value="{{ old($key,$values[$key] ?? ($key==='site_name'?'LARASHOP':'')) }}" @required($key==='site_name')></div>
@endforeach
<div class="mb-3"><label for="setting-secret" class="form-label">Gemini API Key</label><input class="form-control" id="setting-secret" name="gemini_key" type="password" autocomplete="new-password" placeholder="{{ !empty($values['gemini_key'])?'•••••••• · Đã cấu hình':'Nhập API key mới' }}"></div>
@if(!empty($values['gemini_key']))<div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="remove_key" id="remove-key" value="1"><label class="form-check-label" for="remove-key">Xóa khóa đã lưu</label></div>@endif
<button class="btn btn-primary">Lưu cấu hình</button>
</form>
@endsection
