<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Sku;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaidCancellationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function paidOrder(): Order
    {
        $this->actingAs(User::where('role', 'customer')->firstOrFail());
        $sku = Sku::where('sku', 'OX-1')->sole();
        $this->postJson(route('cart.item'), ['sku_id' => $sku->id, 'quantity' => 1, 'action' => 'add'])->assertOk();
        $this->withSession(['checkout_intents' => ['refund-demo' => true]])->post(route('checkout'), [
            'name' => 'Khách thử', 'phone' => '0900000000', 'address' => 'Hải Phòng',
            'method' => 'cod', 'checkout_token' => 'refund-demo',
        ])->assertRedirect();
        $order = Order::where('intent', 'refund-demo')->sole();
        $buyer = auth()->user();
        $this->actingAs(User::factory()->create(['role' => 'owner']))->post(route('admin.order', $order), ['action' => 'cod_paid'])->assertSessionHasNoErrors();
        $this->actingAs($buyer);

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
        $admin = User::factory()->create(['role' => 'owner']);
        $this->actingAs($admin)->get($url)->assertOk()->assertSee('Hủy đơn đã thu tiền');
        $this->post($url, ['action' => 'cancel_paid'])->assertSessionHasErrors('reason');
        $this->post($url, $cancel)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $order->refresh()->status);
        $this->assertSame('review', $order->payment_status);
        $this->assertStringContainsString($cancel['reason'], $order->settlement_note);
        $this->assertSame(0, $order->payments()->where('result', 'refund')->count());
        $this->post($url, $cancel)->assertSessionHasErrors('action');
        $this->assertSame($stock + 1, $sku->refresh()->stock);
        $this->get($url)->assertOk()->assertSee('Lập phiếu hoàn');
        $this->post(route('admin.reconcile', $order), ['action' => 'refund'])->assertSessionHasErrors('action');
        $url = route('admin.refund', $order);
        $data = ['amount' => $order->total, 'note' => 'Đối chiếu chứng từ'];
        $this->post($url, ['action' => 'propose'] + $data)->assertSessionHasNoErrors()->assertRedirect();
        $ticket = \DB::table('refund_requests')->sole()->id;
        $approve = ['action' => 'approve', 'ticket' => $ticket] + $data;
        $this->post($url, $approve)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'owner']))->post($url, $approve)->assertRedirect();
        $record = ['action' => 'record', 'ticket' => $ticket, 'proof' => 'RF-DEMO'] + $data;
        $this->post($url, $record)->assertStatus(409);
        $this->actingAs($admin)->post($url, ['amount' => 1] + $record)->assertStatus(409);
        $this->post($url, $record)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, $record)->assertStatus(409);
        $this->assertDatabaseHas('finance_audits', ['action' => 'refund.recorded #'.$ticket, 'actor_id' => $admin->id]);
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
        $this->actingAs(User::factory()->create(['role' => 'owner']));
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
