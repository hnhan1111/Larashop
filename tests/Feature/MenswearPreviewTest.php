<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sku;
use Database\Seeders\MenswearDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenswearPreviewTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_preview_seeder_is_idempotent_and_the_store_uses_real_skus(): void
    {
        $this->seed(MenswearDemoSeeder::class);
        $this->seed(MenswearDemoSeeder::class);
        $this->assertSame(8, Product::where('slug','like','ls-%')->count());
        $sku = Sku::where('sku','LS-RIDER-1')->sole();
        $this->get('/')->assertOk()->assertSee('OPEN ROAD')->assertSee('SLOW DAYS')->assertSee('Xem nhanh')->assertSee('Áo khoác Rider');
        $this->get(route('product','ls-rider'))->assertOk()->assertSee('Xem sản phẩm 360°')->assertSee('Ảnh minh họa')->assertSee('data-variants',false);
        $this->postJson(route('cart.item'),['sku_id'=>$sku->id,'action'=>'add','quantity'=>1])->assertOk()->assertJsonPath('count',1);
        $this->get(route('cart'))->assertOk()->assertSee('Áo khoác Rider');
        $this->assertSame(8,$sku->fresh()->stock);
    }

    public function test_preview_seeder_rejects_non_sqlite_without_touching_catalog(): void
    {
        config(['database.default'=>'mysql']);
        try {
            $this->expectException(\RuntimeException::class);
            (new MenswearDemoSeeder)->run();
        } finally {
            config(['database.default'=>'sqlite']);
        }
    }
}
