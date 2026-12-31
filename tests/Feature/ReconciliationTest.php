<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Sku;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Xử lý khách thanh toán thừa hoặc thiếu tiền hàng. */
class ReconciliationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'owner']);
    }

    private function sku(): Sku
    {
        return Sku::where('sku', 'OX-1')->firstOrFail();
    }

    private function place(string $method): Order
    {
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

    public function test_only_owners_can_reconcile(): void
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
