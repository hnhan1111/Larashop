<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Sku;
use App\Models\User;
use App\Services\BankWebhook;
use App\Services\Checkout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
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
            'transferAmount' => $this->order->total, 'referenceCode' => 'REF-'.($changes['id'] ?? 42), 'transactionDate' => $this->order->created_at->format('Y-m-d H:i:s'),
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
        $this->actingAs(User::factory()->create(['role' => 'owner']))->post(route('admin.bank.link', 1),
            ['verified' => 1, 'version' => $this->order->trackingVersion(), 'code' => $this->order->code, 'note' => 'Mã sai tài khoản'])->assertStatus(409);
        $this->assertTrue($this->order->refresh()->awaitingPayment());
        $this->assertSame(0, $this->order->payments()->count());
    }

    public function test_only_owner_can_link_unmatched_receipt_once_with_evidence(): void
    {
        $this->sendEvent(['content' => ''])->assertOk();
        $url = route('admin.bank.link', DB::table('bank_events')->sole()->id);
        $data = ['verified' => 1, 'version' => $this->order->trackingVersion(), 'code' => $this->order->code, 'note' => 'Đối chiếu sao kê demo'];
        $this->post($url, $data)->assertForbidden();
        $admin = User::factory()->create(['role' => 'owner']);
        $this->actingAs($admin)->get(route('admin.bank'))->assertOk()->assertSee('Xem trước');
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
        $this->actingAs(User::factory()->create(['role' => 'owner']))->post(route('admin.reconcile', $this->order),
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
        $this->actingAs(User::factory()->create(['role' => 'owner']))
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
        $this->sendEvent(['accountNumber' => '000124'])->assertStatus(503);
        config(['shop.bank_transfer.account' => '000123']);
        $this->order->update(['bank_transfer' => array_replace($this->order->bank_transfer, ['account' => '000124'])]);
        $this->sendEvent()->assertOk();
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
        config(['shop.sepay.verified' => true, 'shop.bank_transfer.bank' => 'TestBank', 'shop.bank_transfer.account' => '000000']);
        $this->assertNull($service->qrUrl($this->order->refresh()));
        // Chỉ kiểm tra URL với dữ liệu giả, không gửi yêu cầu ra ngoài.
        $this->order->bank_transfer = array_replace($this->order->bank_transfer, ['mode' => 'live', 'bank' => 'TestBank', 'account' => '000000']);
        $url = $service->qrUrl($this->order);
        $this->assertStringContainsString('amount='.($this->order->total - 1000), $url);
        $this->assertStringContainsString('des='.$this->order->code, $url);
    }

    public static function examples(): array
    {
        return [
            'exact' => [[500000], 'paid', 0],
            'partial' => [[300000], 'partial', 200000],
            'top_up' => [[300000, 200000], 'paid', 0],
            'split_excess' => [[300000, 250000], 'overpaid', -50000],
            'single_excess' => [[600000], 'overpaid', -100000],
            'after_paid' => [[500000, 100000], 'overpaid', -100000]];
    }

    #[DataProvider('examples')]
    public function test_receipt_series(array $amounts, string $state, int $balance): void
    {
        $o = $this->order;
        $o->update(['total' => 500000]);
        $stock = $this->sku()->stock;
        $url = route('orders.status', $o);
        $version = $this->getJson($url)->json('version');
        foreach ($amounts as $i => $amount) {
            $this->sendEvent(['id' => 101 + $i, 'transferAmount' => $amount, 'content' => $i ? 'CK '.$o->code : $o->code])->assertOk();
            $o->refresh();
            if ($amount === 300000) {
                $this->assertSame('SIMULATION|DemoBank|000123|200000|'.$o->code, app(BankWebhook::class)->qrUrl($o));
            }
        }
        $this->assertNotSame($version, $this->getJson($url)->json('version'));
        $this->assertSame($state, $o->payment_status);
        $this->assertEquals($balance, $o->balance());
        $this->assertEquals(count($amounts), $o->payments()->count());
        $this->assertEquals($stock, $this->sku()->stock);
        $this->assertSame($balance <= 0, $o->paid_at !== null);
    }

    public function test_partial_expiry_preserves_credit_and_restores_once(): void
    {
        $stock = $this->sku()->stock;
        $this->sendEvent(['transferAmount' => 10000])->assertOk();
        $this->travel(25)->hours();
        for ($i = 0; $i < 2; $i++) {
            $this->artisan('shop:expire-orders')->assertSuccessful();
        }
        $this->assertSame('review', $this->order->refresh()->payment_status);
        $this->assertEquals(10000, $this->order->paid_amount);
        $this->assertNull(app(BankWebhook::class)->qrUrl($this->order));
        $this->sendEvent(['id' => 51])->assertOk();
        $this->assertSame('cancelled', $this->order->refresh()->status);
        $this->assertEquals($stock + 1, $this->sku()->stock);
    }

    public function test_wrong_or_missing_code_is_not_inferred_from_amount(): void
    {
        $this->sendEvent(['content' => 'LS123456789ABCDE'])->assertOk();
        $this->sendEvent(['id' => 43, 'content' => 'PAY'])->assertOk();
        $this->assertDatabaseHas('bank_events', ['state' => 'invalid_memo']);
        $this->assertDatabaseHas('bank_events', ['state' => 'unknown_order']);
        $this->assertEquals(0, $this->order->payments()->count());
    }

    public function test_invalid_bank_fields_and_isolation(): void
    {
        foreach ([['referenceCode' => null], ['currency' => 'USD'], ['transactionDate' => '2026-02-30 12:00:00'], ['content' => []], ['id' => '42']] as $bad) {
            $this->sendEvent($bad)->assertStatus(422);
        }
        $this->app->instance('env', 'production');
        try {
            $this->sendEvent()->assertStatus(503);
        } finally {
            $this->app->instance('env', 'testing');
        }
        $this->assertEquals(0, $this->order->payments()->count());
    }

    public function test_finance_policy_private_order_and_reversal(): void
    {
        $o = $this->order;
        $this->sendEvent(['content' => 'SAI'])->assertOk();
        $id = DB::table('bank_events')->sole()->id;
        $this->actingAs(User::factory()->create())->get(route('orders.status', $o))->assertForbidden();
        $this->get(route('admin.bank'))->assertForbidden();
        $tech = User::whereRole('admin')->firstOrFail();
        $this->actingAs($tech)->get(route('admin.system'))->assertOk();
        foreach (['admin.bank', 'admin.finance', 'admin.transactions', 'admin.orders', 'admin.stats'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
        $this->post(route('admin.save', ['users', $tech->id]), ['role' => 'owner', 'active' => 1])->assertForbidden();
        $this->post(route('admin.bank.link', $id))->assertForbidden();
        $this->post(route('admin.refund', $o))->assertForbidden();
        $owner = User::factory()->create(['role' => 'owner']);
        $this->actingAs($owner)->get(route('admin.bank', ['preview' => $id, 'code' => $o->code]))->assertOk()->assertSee('Đủ tiền');
        $data = ['code' => $o->code, 'note' => 'Xác minh sao kê', 'version' => $o->trackingVersion(), 'verified' => 1];
        $this->post(route('admin.bank.link', $id), $data)->assertRedirect();
        $this->assertSame('paid', $o->refresh()->payment_status);
        $this->post(route('admin.bank.undo', $id), $data)->assertRedirect();
        $this->assertSame(0, $o->refresh()->paid_amount);
        $this->post(route('admin.bank.link', $id), ['version' => $o->trackingVersion()] + $data)->assertRedirect();
        $this->assertEquals($o->total, $o->refresh()->paid_amount);
        $this->assertDatabaseHas('finance_audits', ['action' => 'undo #'.$id]);
        $this->get(route('admin.finance'))->assertOk();
    }

    public function test_equal_totals_do_not_identify_orders(): void
    {
        $other = User::factory()->create(['cart' => ['items' => [$this->sku()->id => 1]]]);
        $o = app(Checkout::class)->place($other, ['checkout_token' => 'second', 'method' => 'bank', 'name' => 'Demo', 'phone' => '0900000000', 'address' => 'Demo']);
        $this->assertEquals($this->order->total, $o->total);
        $this->sendEvent(['content' => 'PAY'])->assertOk();
        $this->sendEvent(['id' => 43, 'content' => $o->code])->assertOk();
        $this->assertEquals(0, $this->order->refresh()->paid_amount);
        $this->assertEquals($o->total, $o->refresh()->paid_amount);
        $this->get(route('orders.show', $o))->assertForbidden();
    }

    public function test_expire_without_any_receipt_and_replay_scheduler(): void
    {
        $stock = $this->sku()->stock;
        $this->travel(25)->hours();
        $this->artisan('shop:expire-orders')->assertSuccessful();
        $this->artisan('shop:expire-orders')->assertSuccessful();
        $this->assertSame('expired', $this->order->refresh()->payment_status);
        $this->assertEquals($stock + 1, $this->sku()->stock);
        $this->assertEquals(0, $this->order->payments()->count());
    }

    public function test_simulation_cannot_credit_live_snapshot(): void
    {
        $this->order->update(['bank_transfer' => array_replace($this->order->bank_transfer, ['mode' => 'live'])]);
        $this->sendEvent()->assertOk();
        $this->assertDatabaseHas('bank_events', ['state' => 'bank_mismatch']);
        $this->assertEquals(0, $this->order->payments()->count());
    }

    public function test_shortfall_limit_prevents_large_waiver(): void
    {
        $this->sendEvent(['transferAmount' => 1000])->assertOk();
        $this->actingAs(User::factory()->create(['role' => 'owner']));
        $payload = ['action' => 'waive', 'note' => 'Kiểm tra miễn phần thiếu'];
        $this->post(route('admin.reconcile', $this->order), $payload)->assertSessionHasErrors('action');
        $this->sendEvent(['id' => 43, 'transferAmount' => $this->order->total - 2000])->assertOk();
        $this->post(route('admin.reconcile', $this->order), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('paid',$this->order->refresh()->payment_status);
        $this->assertEquals($this->order->total - 1000,$this->order->paid_amount);
    }
}
