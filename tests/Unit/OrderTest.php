<?php

namespace Tests\Unit;

use App\Models\Order;
use PHPUnit\Framework\TestCase;

class OrderTest extends TestCase
{
    public function test_partial_payment_cannot_authorize_shipping(): void
    {
        $order = new Order(['method' => 'bank', 'status' => 'pending', 'payment_status' => 'partial']);
        $this->assertFalse($order->canAdvancePaymentTo('shipping'));
        $this->assertTrue($order->awaitingPayment());
    }
}
