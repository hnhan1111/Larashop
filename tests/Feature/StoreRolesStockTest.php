<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Sku;
use App\Models\User;
use Database\Seeders\MenswearDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreRolesStockTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_customer_cannot_select_or_submit_out_of_stock_sku(): void
    {
        $this->seed(MenswearDemoSeeder::class);
        $buyer = User::where('role', 'customer')->firstOrFail();
        $sku = Sku::where('sku', 'LS-RIDER-3')->sole();
        $this->assertSame(0, $sku->stock);
        $this->actingAs($buyer)->get(route('product', 'ls-rider'))->assertOk()
            ->assertSee('XL (Hết hàng)');
        $this->postJson(route('cart.item'), ['sku_id' => $sku->id, 'quantity' => 1, 'action' => 'add'])
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->get(route('product', 'ls-havana'))->assertOk()->assertSee('Sản phẩm hết hàng.');
        $this->assertEmpty($buyer->fresh()->cart['items'] ?? []);
        $this->assertSame(0, $sku->fresh()->stock);
    }

    public function test_owner_operates_store_but_cannot_escalate_or_access_technical_settings(): void
    {
        $this->seed(MenswearDemoSeeder::class);
        $owner = User::where('role', 'owner')->sole();
        $admin = User::where('role', 'admin')->firstOrFail();
        $order = Order::firstOrFail();
        $this->actingAs($owner)->get(route('admin.home'))->assertOk()->assertSee('Chủ cửa hàng')->assertDontSee('Kiểm tra hệ thống');
        $this->get(route('admin.index', 'products'))->assertOk()->assertSee('Hết hàng');
        $this->get(route('admin.order', $order))->assertOk();
        $this->get(route('admin.transactions'))->assertOk();
        $this->get(route('admin.stats'))->assertOk();
        $this->get(route('admin.system'))->assertForbidden();
        $this->get(route('admin.settings'))->assertForbidden();
        $this->post(route('admin.save-settings'), ['site_name' => 'Không được sửa'])->assertForbidden();
        $this->get(route('admin.index', 'users'))->assertForbidden();
        $this->get(route('admin.edit', ['users', $owner->id]))->assertForbidden();
        $this->post(route('admin.save', ['users', $owner->id]), ['role' => 'admin', 'active' => 1])->assertForbidden();
        $this->post(route('admin.save', ['users', $admin->id]), ['role' => 'customer', 'active' => 0])->assertForbidden();
        $this->assertSame('owner', $owner->fresh()->role);
        $this->assertTrue($admin->fresh()->active);
        $this->get(route('checkout'))->assertForbidden();
        $this->postJson(route('cart.item'), ['sku_id' => Sku::first()->id, 'quantity' => 1, 'action' => 'add'])->assertForbidden();
    }

    public function test_technical_admin_and_customer_have_distinct_permissions(): void
    {
        $this->seed(MenswearDemoSeeder::class);
        $admin = User::where('role', 'admin')->firstOrFail();
        $buyer = User::where('role', 'customer')->firstOrFail();
        $owner = User::where('role', 'owner')->sole();
        $this->actingAs($admin)->get(route('admin.system'))->assertOk()->assertSee('Kiểm tra hệ thống')->assertSee('Kết nối được');
        $this->get(route('admin.settings'))->assertOk();
        $this->get(route('admin.edit', ['users', $owner->id]))->assertOk()->assertSee('Chủ cửa hàng');
        $this->actingAs($buyer)->get(route('admin.home'))->assertForbidden();
        $this->get(route('admin.system'))->assertForbidden();
        $this->post(route('admin.save', ['users', $buyer->id]), ['role' => 'owner', 'active' => 1])->assertForbidden();
    }

    public function test_role_based_login_and_public_registration_cannot_create_owner(): void
    {
        $this->seed(MenswearDemoSeeder::class);
        $temporary = bin2hex(random_bytes(16));
        User::whereRole('owner')->sole()->forceFill(['password' => $temporary])->save();
        $this->post(route('login'), ['email' => 'owner@larashop.test', 'password' => $temporary])->assertRedirect(route('admin.home'));
        $this->post(route('logout'))->assertRedirect();
        $this->post(route('register'), [
            'name' => 'Test buyer', 'email' => 'new-buyer@example.test', 'password' => 'TestBuyer@2026',
            'password_confirmation' => 'TestBuyer@2026', 'role' => 'owner', 'active' => true,
        ])->assertRedirect(route('home'));
        $this->assertSame('customer',User::where('email','new-buyer@example.test')->sole()->role);
    }
}
