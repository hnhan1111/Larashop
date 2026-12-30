<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Sku;
use App\Models\User;
use App\Services\Vnpay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaidCancellationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function paidOrder(): Order
    {
        config(['shop.vnpay.terminal' => 'DEMO', 'shop.vnpay.secret' => bin2hex(random_bytes(24))]);
        $this->actingAs(User::where('role', 'customer')->firstOrFail());
        $sku = Sku::where('sku', 'OX-1')->sole();
        $this->postJson(route('cart.item'), ['sku_id' => $sku->id, 'quantity' => 1, 'action' => 'add'])->assertOk();
        $this->withSession(['checkout_intents' => ['refund-demo' => true]])->post(route('checkout'), [
            'name' => 'Khách thử', 'phone' => '0900000000', 'address' => 'Hải Phòng',
            'method' => 'vnpay', 'checkout_token' => 'refund-demo',
        ])->assertRedirect();
        $order = Order::where('intent', 'refund-demo')->sole();
        $fields = [
            'vnp_TmnCode' => 'DEMO', 'vnp_TxnRef' => $order->code, 'vnp_Amount' => (string) ($order->total * 100),
            'vnp_ResponseCode' => '00', 'vnp_TransactionStatus' => '00', 'vnp_TransactionNo' => '314159',
        ];
        $this->getJson(route('vnpay.ipn', $fields + ['vnp_SecureHash' => app(Vnpay::class)->sign($fields)]))
            ->assertJsonPath('RspCode', '00');

        return $order->refresh();
    }

    public function test_paid_cancellation_releases_once_and_requires_external_refund_proof(): void
    {
        $order = $this->paidOrder();
        $sku = Sku::where('sku', 'OX-1')->sole();
        $stock = $sku->stock;
        $url = route('admin.update-order', $order);
        $cancel = ['action' => 'cancel_paid', 'reason' => 'Khách yêu cầu hủy'];
        $this->post($url, $cancel)->assertForbidden();
        $admin = User::where('role', 'admin')->firstOrFail();
        $this->actingAs($admin)->get($url)->assertOk()->assertSee('Hủy đơn đã thu tiền');
        $this->post($url, ['action' => 'cancel_paid'])->assertSessionHasErrors('reason');
        $this->post($url, $cancel)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $order->refresh()->status);
        $this->assertSame('review', $order->payment_status);
        $this->assertStringContainsString($cancel['reason'], $order->settlement_note);
        $this->assertSame(0, $order->payments()->where('result', 'refund')->count());
        $this->post($url, $cancel)->assertSessionHasErrors('action');
        $this->assertSame($stock + 1, $sku->refresh()->stock);
        $this->get($url)->assertOk()->assertSee('Mã chứng từ hoàn tiền');
        $url = route('admin.reconcile', $order);
        $refund = ['action' => 'refund', 'note' => 'Đã kiểm tra chứng từ'];
        $this->post($url, $refund)->assertSessionHasErrors(['refund_reference', 'refunded_amount']);
        $refund += ['refund_reference' => 'RF-DEMO', 'refunded_amount' => $order->total];
        $this->post($url, ['refunded_amount' => 1] + $refund)->assertSessionHasErrors('refunded_amount');
        $this->post($url, $refund)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, $refund)->assertSessionHasErrors('refunded_amount');
        $this->assertSame('refunded', $order->refresh()->payment_status);
        $this->assertSame(0, $order->paid_amount);
        $entry = $order->payments()->where('result', 'refund')->sole();
        $this->assertSame($order->total, $entry->amount);
        $this->assertSame($admin->id, $entry->admin_id);
        $this->assertStringContainsString('RF-DEMO', $entry->note);
        $this->assertSame($stock + 1, $sku->refresh()->stock);
    }

    public function test_shipping_order_cannot_be_cancelled_for_a_refund(): void
    {
        $order = $this->paidOrder();
        $this->actingAs(User::where('role', 'admin')->firstOrFail());
        $url = route('admin.update-order', $order);
        foreach (['processing', 'shipping'] as $action) {
            $this->post($url, compact('action'))->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->post($url, ['action' => 'cancel_paid', 'reason' => 'Yêu cầu hủy'])->assertSessionHasErrors('action');
        $this->assertSame('shipping', $order->refresh()->status);
        $this->assertNull($order->released_at);
        $this->assertSame('paid', $order->payment_status);
    }
}
