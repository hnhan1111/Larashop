<?php

namespace Tests\Unit;

use App\Services\Vnpay;
use Tests\TestCase;

class VnpaySignatureTest extends TestCase
{
    public function test_vnpay_signature_sorts_fields_and_encodes_spaces_with_plus(): void
    {
        config(['shop.vnpay.secret' => 'fixture-secret']);
        $fields = ['vnp_TxnRef' => 'LS012', 'vnp_OrderInfo' => 'Thanh toan LS012 + A&B', 'vnp_Amount' => 12900000];
        $encoded = 'vnp_Amount=12900000&vnp_OrderInfo=Thanh+toan+LS012+%2B+A%26B&vnp_TxnRef=LS012';
        $this->assertSame(hash_hmac('sha512', $encoded, 'fixture-secret'), app(Vnpay::class)->sign($fields));
    }
}
