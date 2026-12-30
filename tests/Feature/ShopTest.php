<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Content;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Sku;
use App\Models\User;
use App\Models\Voucher;
use App\Services\AdminCatalog;
use App\Services\Vnpay;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ShopTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function buyer(): User
    {
        return User::where('role', 'customer')->firstOrFail();
    }

    private function admin(): User
    {
        return User::where('role', 'admin')->firstOrFail();
    }

    private function sku(string $code = 'OX-1'): Sku
    {
        return Sku::where('sku', $code)->firstOrFail();
    }

    private function add(?Sku $sku = null, int $quantity = 1)
    {
        return $this->postJson(route('cart.item'), ['sku_id' => ($sku ?? $this->sku())->id, 'quantity' => $quantity, 'action' => 'add']);
    }

    private function shipping(array $extra = []): array
    {
        return $extra + ['name' => 'Nguyễn Hoàng An', 'phone' => '0901234567', 'address' => 'Hải Phòng', 'method' => 'cod', 'checkout_token' => 'checkout-test'];
    }

    private function checkout(array $extra = [])
    {
        return $this->withSession(['checkout_intents' => ['checkout-test' => true]])->post(route('checkout'), $this->shipping($extra));
    }

    private function vnpayOrder(): Order
    {
        config(['shop.vnpay.terminal' => 'DEMO', 'shop.vnpay.secret' => 'fixture-secret', 'shop.vnpay.url' => 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html']);
        $this->actingAs($this->buyer());
        $this->add()->assertOk();
        $this->post(route('cart.voucher'), ['code' => 'KM10'])->assertRedirect(route('cart'));
        $this->checkout(['method' => 'vnpay'])->assertRedirectContains('sandbox.vnpayment.vn');

        return Order::where('method', 'vnpay')->sole();
    }

    private function ipnData(Order $order, array $overrides = []): array
    {
        $fields = $overrides + [
            'vnp_TmnCode' => 'DEMO', 'vnp_TxnRef' => $order->code, 'vnp_Amount' => (string) ($order->total * 100),
            'vnp_ResponseCode' => '00', 'vnp_TransactionStatus' => '00', 'vnp_TransactionNo' => '202611250001',
        ];

        return $fields + ['vnp_SecureHash' => app(Vnpay::class)->sign($fields)];
    }

    public function test_storefront_renders_and_price_filter_matches_the_same_active_variant(): void
    {
        $this->get('/')->assertOk()->assertSee('Sản phẩm nổi bật');
        $this->get(route('catalog', ['min' => 340000, 'max' => 355000, 'sort' => 'low']))->assertOk()
            ->assertSee('Áo sơ mi Oxford trắng')->assertSee('349.000')->assertDontSee('Đầm xanh dáng dài');
        $this->get(route('catalog', ['min' => 340000, 'max' => 345000]))->assertOk()->assertSee('Không tìm thấy sản phẩm');
        $this->get(route('catalog', ['q' => 'BAG-1', 'category' => 'phu-kien']))->assertOk()->assertSee('Balo da màu Cognac');
        $this->get(route('promotions'))->assertOk()->assertSee('KM10');
        $this->get(route('news'))->assertOk()->assertSee('chăm sóc', false);
        $this->get(route('page', 'lien-he'))->assertOk()->assertSee('090 123 4567');
    }

    public function test_variant_payload_image_caching_and_stock_validation(): void
    {
        $product = $this->sku()->product;
        $this->get(route('product', $product->slug))->assertOk()->assertSee('OX-2')->assertSee('349000')->assertSee('Chọn phiên bản để xem tình trạng hàng.');
        $this->get(route('product', 'balo-cognac'))->assertOk()->assertSeeText('Mã hàng: BAG-1');
        $this->add($this->sku('OX-3'))->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $image = $product->images()->first();
        $url = route('image', [$image->id, $image->updated_at->timestamp]);
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->withHeader('If-None-Match', $response->headers->get('etag'))->get($url)->assertStatus(304);
    }

    public function test_registered_user_can_sign_in_and_duplicate_or_inactive_accounts_are_rejected(): void
    {
        $email = 'student@example.test';
        $password = 'LocalTest-only-2026';
        $registration = ['name' => 'Test learner', 'email' => $email, 'password' => $password, 'password_confirmation' => $password];

        $this->post(route('register'), $registration)->assertRedirect();
        $account = User::whereEmail($email)->sole();
        $this->assertAuthenticatedAs($account);
        $this->assertSame('customer', $account->role);
        $this->post(route('logout'))->assertRedirect();
        $this->assertGuest();
        $this->post(route('register'), $registration)->assertSessionHasErrors('email');
        $this->post(route('login'), ['email' => $email, 'password' => 'Wrong-test-value'])->assertSessionHasErrors('email');
        $this->post(route('login'), ['email' => $email, 'password' => $password])->assertRedirect();
        $this->assertAuthenticatedAs($account);

        $account->forceFill(['active' => false])->save();
        $this->actingAs($account->fresh());
        $this->get(route('profile'))->assertForbidden();
        $this->assertGuest();
        $this->post(route('login'), ['email' => $email, 'password' => $password])->assertSessionHasErrors('email');
    }

    public function test_checkout_uses_server_prices_and_quantity_must_be_a_valid_integer(): void
    {
        $this->actingAs($this->buyer());
        $sku = $this->sku();
        foreach ([-1, 100, 'two'] as $invalid) {
            $this->postJson(route('cart.item'), ['sku_id' => $sku->id, 'quantity' => $invalid, 'action' => 'set'])
                ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        }
        $this->add()->assertOk();
        $this->checkout(['name' => '', 'address' => ''])->assertSessionHasErrors(['name', 'address']);
        $this->assertDatabaseMissing('orders', ['intent' => 'checkout-test']);
        $this->checkout(['total' => 1, 'subtotal' => 1, 'paid_amount' => 1])->assertRedirect();

        $order = Order::where('intent', 'checkout-test')->sole();
        $this->assertSame($sku->price + (int) config('shop.shipping'), $order->total);
        $this->assertSame($sku->price, $order->items()->sole()->price);
        $this->assertSame('pending', $order->payment_status);
    }

    public function test_guest_cart_merges_and_cart_updates_and_removes_distinct_skus(): void
    {
        $buyer = $this->buyer();
        $sku = $this->sku();
        $buyer->forceFill(['cart' => ['items' => [$sku->id => 2]]])->save();
        $this->add($sku, 3)->assertOk()->assertJsonPath('count', 3);
        $this->post(route('login'), ['email' => $buyer->email, 'password' => 'Larashop@2026', 'remember' => 1])->assertRedirect('/');
        $this->assertEquals(5, $buyer->fresh()->cart['items'][$sku->id]);
        $this->add($this->sku('OX-2'))->assertOk()->assertJsonPath('count', 6);
        $this->postJson(route('cart.item'), ['sku_id' => $sku->id, 'quantity' => 1, 'action' => 'set'])->assertOk()->assertJsonPath('count', 2);
        $this->postJson(route('cart.item'), ['sku_id' => $sku->id, 'quantity' => 0, 'action' => 'set'])->assertOk()->assertJsonPath('count', 1);
        $this->get(route('cart'))->assertOk()->assertSee('OX-2')->assertDontSee('OX-1');
    }

    public function test_voucher_expiry_and_usage_limit_are_rechecked_at_checkout(): void
    {
        $this->actingAs($this->buyer());
        $this->add()->assertOk();
        $voucher = Voucher::where('code', 'KM10')->firstOrFail();
        $this->post(route('cart.voucher'), ['code' => 'KM10'])->assertSessionHasNoErrors();
        $voucher->update(['ends_at' => now()->subMinute()]);
        $this->checkout()->assertSessionHasErrors('checkout');
        $this->post(route('cart.voucher'), ['code' => 'KM10'])->assertSessionHasErrors('code');
        $voucher->update(['ends_at' => now()->addDay(), 'used' => $voucher->limit]);
        $this->checkout()->assertSessionHasErrors('checkout');
        $this->assertDatabaseMissing('orders', ['intent' => 'checkout-test']);
    }

    public function test_cod_is_idempotent_and_cancellation_releases_inventory_once(): void
    {
        $sku = $this->sku();
        $this->actingAs($this->buyer());
        $this->add($sku, 2)->assertOk();
        $this->post(route('cart.voucher'), ['code' => 'KM10'])->assertSessionHasNoErrors();
        $this->get(route('checkout'))->assertOk()->assertSee('Thông tin giao hàng');
        $this->checkout()->assertSessionHasNoErrors();
        $order = Order::where('intent', 'checkout-test')->sole();
        $this->assertEquals(592200, $order->total);
        $this->assertEquals($sku->stock - 2, $sku->fresh()->stock);
        $this->checkout()->assertRedirect(route('orders.show', $order));
        $this->assertEquals(1, Order::where('intent', 'checkout-test')->count());
        $this->get(route('orders.show', $order))->assertOk()->assertSee('OX-1');
        $this->actingAs($this->admin())->post(route('admin.order', $order), ['action' => 'cancelled'])->assertSessionHasNoErrors();
        $this->post(route('admin.order', $order), ['action' => 'cancelled'])->assertSessionHasErrors('action');
        $this->assertEquals($sku->stock, $sku->fresh()->stock);
        $this->assertEquals(0, Voucher::where('code', 'KM10')->value('used'));
    }

    public function test_incomplete_signed_ipn_does_not_cancel_or_credit_the_order(): void
    {
        $order = $this->vnpayOrder();
        foreach (['01', '0', '05', '99'] as $status) {
            $query = $this->ipnData($order, ['vnp_TransactionStatus' => $status]);
            $this->getJson(route('vnpay.ipn', $query))->assertJsonPath('RspCode', '99');
            $this->assertTrue($order->fresh()->awaitingPayment());
            $this->assertSame(0, $order->payments()->count());
        }
    }

    public function test_ipn_checks_signature_amount_and_duplicates_while_return_is_read_only(): void
    {
        $order = $this->vnpayOrder();
        $valid = $this->ipnData($order);
        $this->get(route('vnpay.return', $valid))->assertOk()->assertSee('đang chờ xác nhận');
        $this->assertSame('pending', $order->fresh()->payment_status);
        $this->getJson(route('vnpay.ipn', array_replace($valid, ['vnp_SecureHash' => str_repeat('0', 128)])))->assertJsonPath('RspCode', '97');
        $this->getJson(route('vnpay.ipn', $this->ipnData($order, ['vnp_Amount' => '1'])))->assertJsonPath('RspCode', '04');
        $this->getJson(route('vnpay.ipn', $valid))->assertJsonPath('RspCode', '00');
        $this->getJson(route('vnpay.ipn', $valid))->assertJsonPath('RspCode', '02');
        $this->assertEquals(1, Payment::where('order_id', $order->id)->count());
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_expiry_releases_stock_and_late_payment_is_flagged_for_reconciliation(): void
    {
        $sku = $this->sku();
        $order = $this->vnpayOrder();
        $this->travel(16)->minutes();
        $this->artisan('shop:expire-orders')->assertSuccessful();
        $this->artisan('shop:expire-orders')->assertSuccessful();
        $this->assertEquals($sku->stock, $sku->fresh()->stock);
        $this->assertEquals(0, Voucher::where('code', 'KM10')->value('used'));
        $this->getJson(route('vnpay.ipn', $this->ipnData($order)))->assertJsonPath('RspCode', '00');
        $this->assertSame('review', $order->fresh()->payment_status);
        $this->assertSame('late', $order->payments()->sole()->result);
        $this->assertEquals($sku->stock, $sku->fresh()->stock);
    }

    public function test_vnpay_unsuccessful_or_cancelled_payment_releases_inventory_without_crediting_funds(): void
    {
        $stock = $this->sku()->stock;
        $order = $this->vnpayOrder();
        $failed = $this->ipnData($order, ['vnp_ResponseCode' => '00', 'vnp_TransactionStatus' => '02']);

        $this->getJson(route('vnpay.ipn', $failed))->assertJsonPath('RspCode', '00');
        $this->assertSame('failed', $order->fresh()->payment_status);
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(0, $order->fresh()->paid_amount);
        $this->assertEquals($stock, $this->sku()->fresh()->stock);
        $this->getJson(route('vnpay.ipn', $failed))->assertJsonPath('RspCode', '02');
        $this->assertSame(1, $order->payments()->count());
    }

    public function test_password_reset_uses_the_broker_token_once(): void
    {
        $user = $this->buyer();
        Notification::fake();
        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasNoErrors();
        $notification = Notification::sent($user, ResetPassword::class)->sole();
        $this->get(route('password.reset', ['token' => $notification->token, 'email' => $user->email]))->assertOk();
        $form = ['token' => $notification->token, 'email' => $user->email, 'password' => 'BrandNewPass123', 'password_confirmation' => 'BrandNewPass123'];
        $this->post(route('password.update'), $form)->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('BrandNewPass123', $user->fresh()->password));
        $this->post(route('password.update'), $form)->assertSessionHasErrors('email');
    }

    public function test_order_and_admin_permissions_and_last_active_admin(): void
    {
        $order = Order::firstOrFail();
        $this->get(route('orders.show', $order))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('orders.show', $order))->assertForbidden();
        $this->get(route('admin.home'))->assertForbidden();
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.order', $order))->assertOk();
        $this->post(route('admin.edit', ['users', $admin->id]), ['role' => 'customer', 'active' => 0])->assertSessionHasErrors('role');
        $this->assertSame('admin', $admin->fresh()->role);
    }

    public function test_dashboard_period_uses_paid_at_and_created_at_independently(): void
    {
        $this->actingAs($this->admin())->get(route('admin.home'))->assertOk()->assertSee('Tổng quan');
        $date = now()->toDateString();
        $order = Order::where('code', 'LSDEMO3')->sole();
        $this->post(route('admin.order', $order), ['action' => 'cod_paid'])->assertSessionHasNoErrors();
        $this->getJson(route('admin.stats', ['period' => 'custom', 'from' => $date, 'to' => $date]))->assertOk()
            ->assertJsonPath('kpi.revenue', $order->total * 2)->assertJsonPath('kpi.orders', 1)->assertJsonPath('kpi.products', 5)
            ->assertJsonCount(1, 'labels');
        $this->getJson(route('admin.stats', ['period' => 'custom', 'from' => $date, 'to' => now()->subDay()->toDateString()]))->assertUnprocessable();
        foreach (['today', 'week', 'month', 'year'] as $period) {
            $this->getJson(route('admin.stats', compact('period')))->assertOk();
        }
    }

    public function test_admin_manages_catalog_variants_content_and_encrypted_settings(): void
    {
        $this->actingAs($this->admin());
        foreach (array_keys(AdminCatalog::SECTIONS) as $section) {
            $this->get(route('admin.index', $section))->assertOk();
        }
        $this->get(route('admin.edit', ['products', 'new']))->assertOk();
        $this->get(route('admin.edit', ['products', $this->sku()->product_id]))->assertOk()
            ->assertSeeText('Mã hàng và tồn kho')->assertSeeText('áo trắng cỡ M dùng mã AO-TRANG-M');
        $this->get(route('admin.settings'))->assertOk();
        $this->post(route('admin.edit', ['products', 'new']), [
            'name' => 'Áo khoác thử', 'slug' => 'ao-khoac-thu', 'category_id' => Category::first()->id, 'description' => 'Áo khoác',
            'active' => 1, 'featured' => 0, 'variable' => 1, 'variants' => [
                ['sku' => 'TEST-S', 'options' => 'Màu=Trắng; Kích cỡ=S', 'stock' => 3, 'price' => 200000, 'original_price' => 240000, 'active' => 1],
                ['sku' => 'TEST-M', 'options' => 'Màu=Trắng; Kích cỡ=M', 'stock' => 4, 'price' => 210000, 'original_price' => 250000, 'active' => 1],
            ],
        ])->assertSessionHasNoErrors();
        $this->assertEquals(2, Product::where('slug', 'ao-khoac-thu')->sole()->skus()->count());
        $this->post(route('admin.edit', ['pages', 'new']), ['title' => 'Trang thử', 'slug' => 'trang-thu', 'active' => 1, 'body' => '<h2 onclick="alert(1)">An toàn</h2><script>alert(2)</script>'])->assertSessionHasNoErrors();
        $this->assertSame('<h2>An toàn</h2>', Content::where('slug', 'trang-thu')->sole()->body);
        $this->post(route('admin.settings'), ['site_name' => 'LARASHOP', 'gemini_key' => 'test-key'])->assertSessionHasNoErrors();
        $this->assertSame('test-key', Crypt::decryptString(Setting::getValue('gemini_key')));
        $this->get(route('admin.settings'))->assertOk()->assertDontSee('test-key');
    }

    public function test_admin_edit_preserves_stock_changed_since_form_was_opened(): void
    {
        $this->actingAs($this->admin());
        $sku = $this->sku();
        $product = $sku->product;
        $form = $product->only(['name', 'slug', 'category_id', 'description', 'active', 'featured', 'variable']);
        $form['variants'] = $product->skus->map(fn ($item) => $item->only(['id', 'sku', 'stock', 'price', 'original_price', 'active'])
            + ['stock_before' => $item->stock, 'options' => collect($item->options)->map(fn ($value, $key) => "$key=$value")->join('; ')])->all();
        $sku->decrement('stock');
        $this->post(route('admin.edit', ['products', $product->id]), $form)->assertSessionHasNoErrors();
        $this->assertEquals($sku->stock, $sku->fresh()->stock);
        $form['variants'][0]['stock'] = 100;
        $this->post(route('admin.edit', ['products', $product->id]), $form)->assertSessionHasErrors('variants');
        $this->assertEquals($sku->stock, $sku->fresh()->stock);
    }

    public function test_chatbot_fallback_and_server_owned_product_cards(): void
    {
        config(['shop.gemini_key' => null]);
        $this->postJson(route('chat'), ['message' => 'Gợi ý sơ mi'])->assertOk()->assertJsonPath('products', []);
        config(['shop.gemini_key' => 'fixture']);
        $product = $this->sku()->product;
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode(['message' => 'Gợi ý sơ mi', 'ids' => [$product->id, 999999]])]]]]]])]);
        $this->postJson(route('chat'), ['message' => 'Gợi ý sơ mi'])->assertOk()->assertJsonCount(1, 'products')
            ->assertJsonPath('products.0.url', route('product', $product->slug))->assertJsonPath('products.0.price', 329000);
    }
}
