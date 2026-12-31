<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function entry(string $result, int $amount, array $extra = []): void
    {
        Order::whereCode('LSDEMO1')->sole()->payments()->create($extra + [
            'event_key' => bin2hex(random_bytes(32)),
            'result' => $result,
            'amount' => $amount,
            'payload' => [],
        ]);
    }

    public function test_only_owner_can_view_payment_history_and_search_refunds(): void
    {
        $this->entry('refund', 18000, ['note' => 'Chứng từ RF-DEMO', 'admin_id' => User::factory()->create(['role' => 'owner'])->id]);
        $this->entry('bank_received', 321000, ['payload' => ['provider_id' => 'sepay:simulation:91', 'bank_reference' => 'BANK-91']]);
        $url = route('admin.transactions');
        $this->get($url)->assertRedirect();
        $this->actingAs(User::whereRole('customer')->firstOrFail())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'owner']));
        $this->get(route('admin.transactions', ['result' => 'refund', 'q' => 'RF-DEMO']))
            ->assertOk()->assertSee('Chứng từ RF-DEMO')->assertDontSee('BANK-91')
            ->assertViewHas('received', 0)->assertViewHas('refunded', 18000)
            ->assertSee(route('admin.order', Order::whereCode('LSDEMO1')->sole()));
        foreach (['BANK-91', 'sepay:simulation:91', 'LSDEMO1'] as $term) {
            $this->get(route('admin.transactions', ['q' => $term]))
                ->assertOk()->assertSee('SePay · SIMULATION')->assertViewHas('received', 321000);
        }
    }

    public function test_filtered_summary_spans_pages_and_excludes_failed_and_waived_amounts(): void
    {
        for ($i = 0; $i < 16; $i++) {
            $this->entry('paid', 1000);
        }
        $this->entry('refund', 2000);
        $this->entry('failed', 8000);
        $this->entry('waived', 3000);
        $this->entry('paid', 5000, ['created_at' => now()->subDays(3)]);
        $this->actingAs(User::factory()->create(['role' => 'owner']));
        $this->get(route('admin.transactions', ['from' => today()->toDateString(), 'to' => today()->toDateString(), 'page' => 2]))
            ->assertOk()->assertViewHas('transactions', fn ($page) => $page->total() === 19 && $page->count() === 4)
            ->assertViewHas('received', 16000)->assertViewHas('refunded', 2000)->assertSee('14.000 ₫');
        $this->getJson(route('admin.transactions', ['from' => '2026-12-03', 'to' => '2026-12-01']))
            ->assertUnprocessable()->assertJsonValidationErrors('to');
    }

    public function test_reviews_distinguish_unresolved_and_checked_vnpay_amounts(): void
    {
        Order::whereCode('LSDEMO1')->update(['method' => 'vnpay']);
        $this->entry('underpaid', 1000, ['transaction_no' => '1201', 'vnpay_transaction_no' => '1201']);
        $this->entry('underpaid', 2000, ['transaction_no' => '1202', 'vnpay_transaction_no' => '1202', 'amount_reviewed_at' => now()]);
        $this->actingAs(User::factory()->create(['role' => 'owner']));
        $this->get(route('admin.transactions', ['review' => 'pending']))
            ->assertOk()->assertSee('Kiểm tra lệch tiền')->assertViewHas('received', 1000);
        $this->get(route('admin.transactions', ['review' => 'done']))
            ->assertOk()->assertViewHas('received', 2000);
    }
}
