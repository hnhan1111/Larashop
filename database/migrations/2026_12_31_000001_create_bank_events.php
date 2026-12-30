<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Hộp thư webhook, kể cả khi chưa biết đơn. Chỉ payments được tính vào sổ tiền.
        Schema::create('bank_events', function (Blueprint $table) {
            $table->id();
            $table->string('external_id', 64)->unique();
            $table->char('digest', 64);
            $table->char('destination', 64);
            $table->string('reference', 100)->nullable();
            $table->string('memo_code', 32)->nullable();
            $table->unsignedBigInteger('amount');
            $table->string('state', 32)->index();
            $table->foreignId('payment_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_events');
    }
};
