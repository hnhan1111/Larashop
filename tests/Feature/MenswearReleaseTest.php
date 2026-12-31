<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sku;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenswearReleaseTest extends TestCase
{
    use RefreshDatabase;
    protected $seed = true;

    public function test_explicit_catalog_import_preserves_existing_users_orders_payments_stock_and_custom_banners(): void
    {
        $users = User::count();
        $orders = Order::count();
        $payments = Payment::count();
        $original = Sku::where('sku','OX-1')->sole();
        $stock = $original->stock;
        Content::where('kind','banner')->where('slug','oxford')->update(['title'=>'Banner đang tùy chỉnh']);
        $this->artisan('shop:install-menswear-catalog')->assertExitCode(1);
        $this->assertSame(0,Product::where('slug','like','ls-%')->count());
        $this->artisan('shop:install-menswear-catalog',['--confirm'=>true])->assertExitCode(0);
        $this->assertSame(8,Product::where('slug','like','ls-%')->count());
        $rider = Sku::where('sku','LS-RIDER-1')->sole();
        $rider->update(['stock'=>3]);
        $this->artisan('shop:install-menswear-catalog',['--confirm'=>true])->assertExitCode(0);
        $this->assertSame(3,$rider->fresh()->stock);
        $this->assertSame($stock,$original->fresh()->stock);
        $this->assertSame($users,User::count());
        $this->assertSame($orders,Order::count());
        $this->assertSame($payments,Payment::count());
        $this->assertTrue(Content::where('kind','banner')->where('slug','oxford')->sole()->active);
        $this->assertFalse(Content::where('kind','banner')->where('slug','he-thanh-thoi')->sole()->active);
        $this->assertSame(3,Content::where('kind','banner')->where('slug','like','ls-%')->count());
    }
}
