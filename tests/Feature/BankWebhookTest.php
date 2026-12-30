<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Sku;
use App\Models\User;
use App\Services\BankWebhook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BankWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Order $order;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        $this->secret = bin2hex(random_bytes(24));
        config([
            'shop.bank_transfer' => ['bank' => 'DemoBank', 'account' => '000123', 'holder' => 'SIMULATION'],
            'shop.sepay' => ['mode' => 'simulation', 'gateway' => 'DemoBank', 'secret' => $this->secret],
        ]);
        $this->actingAs(User::whereRole('customer')->firstOrFail());
        $this->postJson(route('cart.item'), ['sku_id' => $this->sku()->id, 'quantity' => 1, 'action' => 'add'])->assertOk();
        $this->withSession(['checkout_intents' => ['demo' => true]])->post(route('checkout'), [
            'method' => 'bank', 'checkout_token' => 'demo', 'name' => 'Demo',
            'phone' => '0900000000', 'address' => 'Hải Phòng',
        ])->assertSessionHasNoErrors();
        $this->order = Order::whereIntent('demo')->sole();
    }

    private function sku(): Sku
    {
        return Sku::whereSku('OX-1')->sole();
    }

    private function sendEvent(array $changes = [], int $age = 0)
    {
        $raw = json_encode($changes + [
            'id' => 42, 'gateway' => 'DemoBank', 'accountNumber' => '000123',
            'transferType' => 'in', 'content' => 'PAY '.$this->order->code,
            'transferAmount' => $this->order->total, 'referenceCode' => '',
        ], JSON_PRETTY_PRINT);
        $ts = time() - $age;

        return $this->call('POST', route('sepay.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SEPAY_TIMESTAMP' => (string) $ts,
            'HTTP_X_SEPAY_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.'.$raw, $this->secret),
        ], $raw);
    }

    public function test_exact_receipt_replay_and_conflicting_event(): void
    {
        $stock = $this->sku()->stock;
        $this->get(route('orders.show', $this->order))->assertOk()->assertSee('SIMULATION')->assertSee('Sao chép')->assertDontSee('qr.sepay.vn');
        $this->sendEvent()->assertExactJson(['success' => true]);
        $this->sendEvent()->assertOk();
        $this->sendEvent(['transferAmount' => 1])->assertStatus(409);
        $this->assertSame('paid', $this->order->refresh()->payment_status);
        $this->assertSame(1, $this->order->payments()->count());
        $this->assertEquals($stock, $this->sku()->stock);
    }

    public function test_rejects_untrusted_or_malformed_payload_and_provider_outage(): void
    {
        $this->sendEvent([], 301)->assertUnauthorized();
        foreach ([0, -1, '500', 1.5] as $amount) {
            $this->sendEvent(['transferAmount' => $amount])->assertStatus(422);
        }
        $this->sendEvent(['status' => 'failed'])->assertStatus(422);
        $this->secret = str_repeat('x', 48);
        $this->sendEvent()->assertUnauthorized();
        config(['shop.sepay.secret' => null]);
        $this->sendEvent()->assertStatus(503);
        $this->assertDatabaseCount('bank_events', 0);
        $this->assertTrue($this->order->refresh()->awaitingPayment());
    }

    public function test_wrong_account_outbound_and_ambiguous_codes_never_auto_credit(): void
    {
        foreach ([['accountNumber' => '000124'], ['gateway' => 'Other'], ['transferType' => 'out'],
            ['subAccount' => 'VA'], ['content' => 'LSAAAAAAAAAAAAAA'], ['code' => 'OTHER'],
            ['content' => $this->order->code.' LSBBBBBBBBBBBBBB']] as $i => $change) {
            $this->sendEvent(['id' => $i + 1] + $change)->assertOk();
        }
        $this->assertDatabaseCount('bank_events', 7);
        $this->actingAs(User::whereRole('admin')->firstOrFail())->post(route('admin.bank.link', 1),
            ['code' => $this->order->code, 'note' => 'Mã sai tài khoản'])->assertStatus(409);
        $this->assertTrue($this->order->refresh()->awaitingPayment());
        $this->assertSame(0, $this->order->payments()->count());
    }

    public function test_only_admin_can_link_unmatched_receipt_once_with_evidence(): void
    {
        $this->sendEvent(['content' => null])->assertOk();
        $url = route('admin.bank.link', DB::table('bank_events')->sole()->id);
        $data = ['code' => $this->order->code, 'note' => 'Đối chiếu sao kê demo'];
        $this->post($url, $data)->assertForbidden();
        $admin = User::whereRole('admin')->firstOrFail();
        $this->actingAs($admin)->get(route('admin.bank'))->assertOk()->assertSee('Gắn và ghi nhận');
        $this->post($url, ['code' => $this->order->code])->assertSessionHasErrors('note');
        $this->post($url, $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, $data)->assertStatus(409);
        $payment = $this->order->payments()->sole();
        $this->assertEquals($admin->id, $payment->admin_id);
        $this->assertSame($data['note'], $payment->note);
        $this->assertSame('paid', $this->order->refresh()->payment_status);
    }

    public function test_partial_topups_overpayment_and_reference_deduplication(): void
    {
        $this->sendEvent(['transferAmount' => $this->order->total - 3000])->assertOk();
        $this->assertSame('partial', $this->order->refresh()->payment_status);
        $this->assertFalse($this->order->canAdvancePaymentTo('shipping'));
        $this->sendEvent(['id' => 43, 'transferAmount' => 1000])->assertOk();
        $this->assertSame(2000, $this->order->refresh()->balance());
        $this->sendEvent(['id' => 44, 'transferAmount' => 2000])->assertOk();
        $this->assertSame('paid', $this->order->refresh()->payment_status);
        foreach ([45, 46] as $id) {
            $this->sendEvent(['id' => $id, 'transferAmount' => 500, 'referenceCode' => 'REF-A'])->assertOk();
        }
        $this->assertSame('overpaid', $this->order->refresh()->payment_status);
        $this->assertSame(-500, $this->order->balance());
        $this->actingAs(User::whereRole('admin')->firstOrFail())->post(route('admin.reconcile', $this->order),
            ['action' => 'bank_receive', 'reference' => 'REF-B', 'amount' => 100])->assertSessionHasErrors('action');
    }

    public function test_late_receipt_releases_inventory_only_once(): void
    {
        $stock = $this->sku()->stock;
        $this->travel(25)->hours();
        $this->sendEvent()->assertOk();
        $this->sendEvent()->assertOk();
        $this->assertSame('review', $this->order->refresh()->payment_status);
        $this->assertSame('cancelled', $this->order->status);
        $this->assertSame('late', $this->order->payments()->sole()->result);
        $this->assertEquals($stock + 1, $this->sku()->stock);
    }

    public function test_bank_payment_after_admin_cancellation_never_reopens_order(): void
    {
        $stock = $this->sku()->stock;
        $this->actingAs(User::whereRole('admin')->firstOrFail())
            ->post(route('admin.update-order', $this->order), ['action' => 'cancelled'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->sendEvent()->assertOk();
        $this->assertSame('cancelled', $this->order->refresh()->status);
        $this->assertSame('review', $this->order->payment_status);
        $this->assertEquals($stock + 1, $this->sku()->stock);
    }

    public function test_webhook_cannot_credit_an_order_with_another_destination_snapshot(): void
    {
        config(['shop.bank_transfer.account' => '000124']);
        $this->sendEvent(['accountNumber' => '000124'])->assertOk();
        $this->assertDatabaseHas('bank_events', ['state' => 'bank_mismatch']);
        $this->assertTrue($this->order->refresh()->awaitingPayment());
        config(['shop.sepay.mode' => 'disabled']);
        $this->sendEvent()->assertStatus(503);
        $this->assertSame(0, $this->order->payments()->count());
    }

    public function test_qr_requires_verified_configuration_and_uses_remaining_balance(): void
    {
        $this->sendEvent(['transferAmount' => 1000])->assertOk();
        $service = app(BankWebhook::class);
        config(['shop.sepay.mode' => 'live']);
        $this->assertNull($service->qrUrl($this->order));
        config(['shop.sepay.verified' => true]);
        $this->assertNull($service->qrUrl($this->order->refresh()));
        // Chỉ kiểm tra URL với dữ liệu giả, không gửi yêu cầu ra ngoài.
        $this->order->bank_transfer = array_replace($this->order->bank_transfer, ['mode' => 'live']);
        $url = $service->qrUrl($this->order);
        $this->assertStringContainsString('amount='.($this->order->total - 1000), $url);
        $this->assertStringContainsString('des='.$this->order->code, $url);
    }
}
