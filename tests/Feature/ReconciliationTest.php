<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Sku;
use App\Models\User;
use App\Services\Vnpay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Xử lý khách thanh toán thừa hoặc thiếu tiền hàng. */
class ReconciliationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function admin(): User
    {
        return User::where('role', 'admin')->firstOrFail();
    }

    private function sku(): Sku
    {
        return Sku::where('sku', 'OX-1')->firstOrFail();
    }

    private function place(string $method): Order
    {
        config(['shop.vnpay.terminal' => 'DEMO', 'shop.vnpay.secret' => 'fixture-secret', 'shop.vnpay.url' => 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html']);
        $this->actingAs(User::where('role', 'customer')->firstOrFail());
        $this->postJson(route('cart.item'), ['sku_id' => $this->sku()->id, 'quantity' => 1, 'action' => 'add'])->assertOk();
        if ($method === 'bank') {
            $this->get(route('checkout'))->assertOk()->assertSee('Chuyển khoản ngân hàng sau khi đặt hàng');
        }
        $this->withSession(['checkout_intents' => ['t' => true]])->post(route('checkout'), [
            'name' => 'Nguyễn Hoàng An', 'phone' => '0901234567', 'address' => 'Hải Phòng', 'method' => $method, 'checkout_token' => 't',
        ]);

        return Order::where('intent', 't')->sole();
    }

    private function ipn(Order $order, int $amountVnd, string $txn = '202611250001'): array
    {
        $fields = [
            'vnp_TmnCode' => 'DEMO', 'vnp_TxnRef' => $order->code, 'vnp_Amount' => (string) ($amountVnd * 100),
            'vnp_ResponseCode' => '00', 'vnp_TransactionStatus' => '00', 'vnp_TransactionNo' => $txn,
        ];

        return $this->getJson(route('vnpay.ipn', $fields + ['vnp_SecureHash' => app(Vnpay::class)->sign($fields)]))->json();
    }

    private function reconcile(Order $order, array $data)
    {
        return $this->guard($this->actingAs($this->admin())->post(route('admin.reconcile', $order), $data));
    }

    private function updateOrder(Order $order, string $action)
    {
        return $this->guard($this->actingAs($this->admin())->post(route('admin.order', $order), ['action' => $action]));
    }

    /** assertSessionHasNoErrors không bắt được lỗi 500, nên kiểm tra riêng. */
    private function guard($response)
    {
        $this->assertLessThan(500, $response->getStatusCode(), 'Server error: '.($response->exception?->getMessage() ?? ''));

        return $response;
    }

    public function test_underpayment_is_recorded_as_partial_and_keeps_the_order_and_stock(): void
    {
        $stock = $this->sku()->stock;
        $order = $this->place('vnpay');
        $this->assertEquals($stock - 1, $this->sku()->stock);
        $this->assertSame('04', $this->ipn($order, $order->total - 20000)['RspCode']);
        $this->assertSame('02', $this->ipn($order, $order->total - 20000)['RspCode']); // VNPay gọi lại không ghi trùng
        $order->refresh();
        $this->assertSame('partial', $order->payment_status);
        $this->assertEquals($order->total - 20000, $order->paid_amount);
        $this->assertEquals(20000, $order->balance());
        $this->assertSame(1, $order->payments()->where('result', 'underpaid')->count());
        $this->travel(30)->minutes();
        $this->artisan('shop:expire-orders')->assertSuccessful();
        $this->assertSame('partial', $order->fresh()->payment_status);
        $this->assertEquals($stock - 1, $this->sku()->stock);
        $this->get(route('vnpay.return', [...$this->signed($order, $order->total - 20000)]))->assertOk()->assertSee('thấp hơn');
    }

    private function signed(Order $order, int $amount): array
    {
        $fields = ['vnp_TmnCode' => 'DEMO', 'vnp_TxnRef' => $order->code, 'vnp_Amount' => (string) ($amount * 100), 'vnp_ResponseCode' => '00', 'vnp_TransactionStatus' => '00', 'vnp_TransactionNo' => '202611250001'];

        return $fields + ['vnp_SecureHash' => app(Vnpay::class)->sign($fields)];
    }

    public function test_small_shortfall_can_be_waived_but_large_one_cannot(): void
    {
        $order = $this->place('vnpay');
        $this->ipn($order, $order->total - 20000);
        $this->reconcile($order, ['action' => 'waive', 'note' => ''])->assertSessionHasErrors('note');
        config(['shop.max_waive' => 10000]);
        $this->reconcile($order, ['action' => 'waive', 'note' => 'Khách xin bỏ lẻ'])->assertSessionHasErrors('action');
        $this->assertSame('partial', $order->fresh()->payment_status);
        config(['shop.max_waive' => 50000]);
        $this->reconcile($order, ['action' => 'waive', 'note' => 'Khách xin bỏ lẻ'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame(20000, $order->payments()->where('result', 'waived')->sole()->amount);
    }

    public function test_customer_can_top_up_the_shortfall_by_bank_transfer(): void
    {
        $order = $this->place('vnpay');
        $this->ipn($order, $order->total - 100000);
        $this->reconcile($order, ['action' => 'receive', 'note' => 'CK 123456'])->assertSessionHasErrors('amount');
        $this->reconcile($order, ['action' => 'receive', 'amount' => 60000, 'note' => 'CK 123456'])->assertSessionHasNoErrors();
        $this->assertSame('partial', $order->fresh()->payment_status);
        $this->assertEquals(40000, $order->fresh()->balance());
        $this->reconcile($order, ['action' => 'receive', 'amount' => 40000, 'note' => 'CK 123457'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertNotNull($order->fresh()->paid_at);
    }

    public function test_overpayment_blocks_cancel_until_the_excess_is_refunded(): void
    {
        $order = $this->place('vnpay');
        $this->assertSame('04', $this->ipn($order, $order->total + 20000)['RspCode']);
        $order->refresh();
        $this->assertSame('overpaid', $order->payment_status);
        $this->assertEquals(-20000, $order->balance());
        $this->updateOrder($order, 'cancelled')->assertSessionHasErrors('action');
        $this->actingAs($this->admin())->get(route('admin.order', $order))->assertOk()->assertSee('Cần hoàn lại cho khách');
        $this->reconcile($order, ['action' => 'refund', 'note' => ''])->assertSessionHasErrors('note');
        $this->reconcile($order, ['action' => 'refund', 'note' => 'Hoàn CK 998877'])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertEquals($order->total, $order->paid_amount);
        $this->assertSame(20000, $order->payments()->where('result', 'refund')->sole()->amount);
        $this->reconcile($order, ['action' => 'refund', 'note' => 'Hoàn lần hai'])->assertSessionHasErrors('action');
    }

    public function test_second_successful_transaction_on_a_paid_order_is_flagged_as_overpaid(): void
    {
        $order = $this->place('vnpay');
        $this->assertSame('00', $this->ipn($order, $order->total)['RspCode']);
        $this->assertSame('02', $this->ipn($order, $order->total, '202611250002')['RspCode']);
        $order->refresh();
        $this->assertSame('overpaid', $order->payment_status);
        $this->assertEquals($order->total, -$order->balance());
        $this->reconcile($order, ['action' => 'refund', 'note' => 'Hoàn giao dịch trùng'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_vnpay_amount_mismatch_cannot_authorize_fulfillment_before_review(): void
    {
        $order = $this->place('vnpay');

        $this->assertSame('04', $this->ipn($order, $order->total + 10000)['RspCode']);
        $this->assertFalse($order->fresh()->canAdvancePaymentTo('shipping'));
        $this->updateOrder($order, 'processing')->assertSessionHasErrors('action');
        $payment = $order->payments()->sole();
        $data = ['action' => 'review_vnpay', 'payment_id' => $payment->id, 'note' => 'Đã đối chiếu giao dịch thử'];
        $this->reconcile($order, $data)->assertSessionHasNoErrors();
        $this->assertNotNull($payment->fresh()->amount_reviewed_at);
        $this->reconcile($order, $data)->assertSessionHasErrors('action');
        $this->updateOrder($order, 'processing')->assertSessionHasNoErrors();
        $this->assertTrue($order->fresh()->canAdvancePaymentTo('shipping'));
    }

    public function test_cancelling_a_partial_order_releases_stock_and_requires_a_refund(): void
    {
        $stock = $this->sku()->stock;
        $order = $this->place('vnpay');
        $this->ipn($order, 100000);
        $this->updateOrder($order, 'cancelled')->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('review', $order->payment_status);
        $this->assertEquals($stock, $this->sku()->stock);
        $this->reconcile($order, ['action' => 'receive', 'amount' => 1000, 'note' => 'x y z'])->assertSessionHasErrors('action');
        $this->reconcile($order, ['action' => 'refund', 'note' => 'Hoàn 100k'])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('refunded', $order->payment_status);
        $this->assertEquals(0, $order->paid_amount);
    }

    public function test_late_payment_can_be_refunded(): void
    {
        $order = $this->place('vnpay');
        $this->travel(16)->minutes();
        $this->artisan('shop:expire-orders')->assertSuccessful();
        $this->ipn($order, $order->total);
        $this->assertSame('review', $order->fresh()->payment_status);
        $this->reconcile($order, ['action' => 'refund', 'note' => 'Hoàn đơn quá hạn'])->assertSessionHasNoErrors();
        $this->assertSame('refunded', $order->fresh()->payment_status);
    }

    public function test_cod_cash_collected_short_then_completed(): void
    {
        $order = $this->place('cod');
        $this->reconcile($order, ['action' => 'receive', 'amount' => 100000, 'note' => 'Shipper thu thiếu'])->assertSessionHasNoErrors();
        $this->assertSame('partial', $order->fresh()->payment_status);
        $this->updateOrder($order, 'processing')->assertSessionHasNoErrors();
        $this->updateOrder($order, 'shipping')->assertSessionHasErrors('action');
        $this->reconcile($order, ['action' => 'receive', 'amount' => $order->total - 100000, 'note' => 'Thu nốt'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    private function configureBank(): void
    {
        config(['shop.bank_transfer' => ['bank' => 'Ngân hàng kiểm thử', 'account' => '0010123456', 'holder' => 'LARASHOP TEST']]);
    }

    private function bankReceipt(Order $order, int $amount, string $reference)
    {
        return $this->reconcile($order, ['action' => 'bank_receive', 'amount' => $amount, 'reference' => $reference, 'note' => 'Ghi chú nội bộ']);
    }

    public function test_order_tracking_is_private_read_only_and_changes_after_receipt(): void
    {
        $this->configureBank();
        $order = $this->place('bank');
        $url = route('orders.status', $order);
        $initial = $this->getJson($url)->assertOk()->assertJsonCount(2)
            ->assertJsonStructure(['version', 'now'])->json('version');
        $this->assertSame($order->trackingVersion(), $initial);
        $this->assertTrue($order->fresh()->awaitingPayment());
        $this->actingAs(User::factory()->create())->getJson($url)->assertForbidden();
        $this->bankReceipt($order, 1000, 'DEMO-TRACK')->assertSessionHasNoErrors();
        $this->actingAs($order->user);
        $updated = $this->getJson($url)->assertOk();
        $this->assertStringContainsString('no-store', $updated->headers->get('Cache-Control'));
        $this->assertNotSame($initial, $updated->json('version'));
        $this->assertSame('partial', $order->fresh()->payment_status);
    }

    public function test_direct_bank_order_requires_admin_statement_even_with_signed_vnpay_ipn(): void
    {
        $this->configureBank();
        $order = $this->place('bank');
        $this->get(route('orders.show', $order))->assertOk()
            ->assertSee('Sao chép')->assertSee('đối chiếu sao kê');
        $this->assertSame('01', $this->ipn($order, $order->total)['RspCode']);
        $this->assertTrue($order->fresh()->awaitingPayment());
        $this->assertSame(0, $order->payments()->count());

        $this->bankReceipt($order, $order->total, 'BANK-DEMO')->assertSessionHasNoErrors();
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame($this->admin()->id, $order->payments()->sole()->admin_id);
    }

    public function test_pay_later_displays_order_details_and_requires_reconciled_money_before_shipping(): void
    {
        $this->configureBank();
        $order = $this->place('bank');
        config(['shop.bank_transfer.account' => '9999999999']);
        $this->get(route('orders.show', $order))->assertOk()
            ->assertSeeInOrder(['Thông tin chuyển khoản', '0010123456', 'Nội dung chuyển khoản', $order->code, 'Số tiền cần chuyển'])
            ->assertSee(number_format($order->total, 0, ',', '.').' ₫')->assertDontSee('9999999999');
        $this->assertSame('pending', $order->payment_status);
        $this->assertEqualsWithDelta(86400, $order->expires_at->timestamp - now()->timestamp, 2);
        $this->updateOrder($order, 'processing')->assertSessionHasErrors('action');
        $this->bankReceipt($order, $order->total - 20000, 'BANK-0001')->assertSessionHasNoErrors();
        $this->bankReceipt($order, $order->total - 20000, 'bank-0001')->assertSessionHasErrors('reference');
        $this->assertSame('partial', $order->fresh()->payment_status);
        $this->assertSame(1, $order->payments()->count());
        $this->updateOrder($order, 'processing')->assertSessionHasErrors(['action' => 'Cần xác nhận thanh toán trước khi thực hiện thao tác này.']);
        $this->bankReceipt($order, 50000, 'BANK-0002')->assertSessionHasNoErrors();
        $this->assertSame('overpaid', $order->fresh()->payment_status);
        $this->reconcile($order, ['action' => 'refund', 'note' => 'Hoàn CK BANK-0003'])->assertSessionHasNoErrors();
        $this->assertSame(30000, $order->payments()->where('result', 'refund')->sole()->amount);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->updateOrder($order, 'processing')->assertSessionHasNoErrors();
        $this->updateOrder($order, 'shipping')->assertSessionHasNoErrors();
        $this->actingAs($order->user)->get(route('orders.show', $order))->assertOk()
            ->assertSee('Lịch sử thanh toán')->assertSee('BANK-0001')->assertSee('Đã hoàn tiền cho khách')
            ->assertDontSee('Ghi chú nội bộ');
    }

    public function test_late_bank_receipt_is_recorded_for_refund_without_reopening_order(): void
    {
        $this->configureBank();
        $stock = $this->sku()->stock;
        $order = $this->place('bank');
        $this->travel(25)->hours();
        $this->artisan('shop:expire-orders')->assertSuccessful();
        $this->assertSame('expired', $order->fresh()->payment_status);
        $this->assertSame($stock, $this->sku()->stock);
        $this->bankReceipt($order, $order->total, 'BANK-LATE')->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('cancelled', $order->status);
        $this->assertSame('review', $order->payment_status);
        $this->assertSame('late', $order->payments()->sole()->result);
        $this->reconcile($order, ['action' => 'refund', 'note' => 'Hoàn đơn quá hạn'])->assertSessionHasNoErrors();
        $this->assertSame('refunded', $order->fresh()->payment_status);
    }

    public function test_vnpay_qr_fallback_preserves_the_order_without_losing_vnpay_callbacks(): void
    {
        $this->configureBank();
        $order = $this->place('vnpay');
        $this->actingAs(User::factory()->create())->post(route('orders.bank', $order))->assertForbidden();
        $this->actingAs($order->user)->get(route('orders.show', $order))->assertOk()->assertSee('Chuyển sang chuyển khoản');
        $this->post(route('orders.bank', $order))->assertRedirect(route('orders.show', $order));
        $order->refresh();
        $this->assertSame('vnpay', $order->method);
        $this->assertSame('0010123456', $order->bank_transfer['account']);
        $this->assertSame(1, Order::where('intent', 't')->count());
        $this->travel(20)->minutes();
        $this->post(route('orders.bank', $order))->assertRedirect(route('orders.show', $order));
        $this->assertEquals($order->expires_at, $order->fresh()->expires_at);
        $this->artisan('shop:expire-orders')->assertSuccessful();
        $this->assertSame('pending', $order->fresh()->payment_status);
        $failed = $this->signed($order, $order->total);
        unset($failed['vnp_SecureHash']);
        $failed['vnp_ResponseCode'] = '24';
        $failed['vnp_TransactionStatus'] = '02';
        $this->getJson(route('vnpay.ipn', $failed + ['vnp_SecureHash' => app(Vnpay::class)->sign($failed)]))->assertJsonPath('RspCode', '00');
        $this->assertSame('pending', $order->fresh()->payment_status);
        $this->assertSame('00', $this->ipn($order, $order->total)['RspCode']);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->bankReceipt($order, $order->total, 'BANK-DUPLICATE')->assertSessionHasNoErrors();
        $this->assertSame('overpaid', $order->fresh()->payment_status);
    }

    public function test_only_admins_can_reconcile(): void
    {
        $order = $this->place('cod');
        $this->actingAs(User::where('role', 'customer')->firstOrFail())
            ->post(route('admin.reconcile', $order), ['action' => 'receive', 'amount' => 1, 'note' => 'hack'])->assertForbidden();
        $this->assertSame(0, $order->payments()->count());
    }

    public function test_security_headers_are_sent(): void
    {
        $this->get('/')->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }
}
