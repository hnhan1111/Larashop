<?php

namespace Tests\Feature;

use App\Models\Offer;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Chatbot tư vấn (Gemini) trong nút chat. Gọi API được giả lập, không cần key thật. */
class ChatTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function inStockProduct(): Product
    {
        return Product::whereHas('offers', fn ($q) => $q->where('stock', '>', 0))->firstOrFail();
    }

    public function test_without_api_key_the_chat_falls_back_politely(): void
    {
        config(['shop.gemini_key' => null]);
        Http::fake();
        $this->postJson(route('chat'), ['message' => 'áo sơ mi'])->assertOk()
            ->assertJsonPath('products', [])->assertJsonPath('message', fn ($m) => str_contains($m, 'chưa khả dụng'));
        Http::assertNothingSent();
    }

    public function test_chat_returns_only_real_in_stock_products_and_uses_current_model_settings(): void
    {
        config(['shop.gemini_key' => 'test-key', 'shop.gemini_model' => 'gemini-3.5-flash-lite', 'shop.gemini_thinking' => 'minimal']);
        $product = $this->inStockProduct();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [[
            'text' => json_encode(['message' => 'Mình gợi ý mẫu này nhé.', 'ids' => [$product->id, 999999]]),
        ]]]]]])]);

        $response = $this->postJson(route('chat'), ['message' => 'Tìm áo đi làm'])->assertOk();
        $response->assertJsonPath('message', 'Mình gợi ý mẫu này nhé.');
        $this->assertCount(1, $response->json('products')); // id bịa 999999 bị loại
        $this->assertStringContainsString($product->slug, $response->json('products.0.url'));

        Http::assertSent(function (Request $request) {
            $generation = $request['generationConfig'];

            return str_contains($request->url(), 'models/gemini-3.5-flash-lite:generateContent')
                && $request->hasHeader('x-goog-api-key', 'test-key')
                && $generation['thinkingConfig'] === ['thinkingLevel' => 'minimal']
                && ! isset($generation['thinkingConfig']['thinkingBudget']);
        });
    }

    public function test_invalid_thinking_level_is_omitted_and_api_errors_fall_back(): void
    {
        config(['shop.gemini_key' => 'test-key', 'shop.gemini_thinking' => 'bogus']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'boom']], 400)]);
        $this->postJson(route('chat'), ['message' => 'xin chào'])->assertOk()->assertJsonPath('products', []);
        Http::assertSent(fn (Request $request) => ! isset($request['generationConfig']['thinkingConfig']));
    }

    public function test_message_is_validated(): void
    {
        $this->postJson(route('chat'), ['message' => ''])->assertStatus(422);
        $this->postJson(route('chat'), ['message' => str_repeat('a', 351)])->assertStatus(422);
    }
}
