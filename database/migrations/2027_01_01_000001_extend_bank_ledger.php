<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_events', function (Blueprint $t) {
            $t->dateTime('transferred_at')->nullable();
            $t->text('memo')->nullable();
        });
        Schema::create('refund_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained();
            $t->foreignId('maker')->constrained('users');
            $t->foreignId('reviewer')->nullable()->constrained('users');
            $t->foreignId('recorder')->nullable()->constrained('users');
            $t->unsignedBigInteger('amount');
            $t->string('state', 20);
            $t->string('reason', 500);
            $t->string('proof', 80)->nullable()->unique();
            $t->timestamps();
            $t->index(['order_id', 'state']);
        });
        Schema::create('finance_audits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained();
            $t->foreignId('actor_id')->nullable()->constrained('users');
            $t->string('action', 80);
            $t->json('previous');
            $t->json('current');
            $t->string('reason', 500);
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        if (DB::table('finance_audits')->exists() || DB::table('refund_requests')->exists() || DB::table('bank_events')->whereNotNull('transferred_at')->exists()) {
            throw new RuntimeException('Giữ nguyên sổ đã phát sinh. Chỉ quay lui mã sau khi kiểm tra tương thích.');
        }
        Schema::drop('finance_audits');
        Schema::drop('refund_requests');
        Schema::table('bank_events', fn (Blueprint $t) => $t->dropColumn(['transferred_at', 'memo']));
    }
};
