<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            // Số tiền thực nhận ròng (đã trừ hoàn tiền). So với `total` để biết thừa/thiếu.
            $t->unsignedBigInteger('paid_amount')->default(0)->after('total');
            $t->text('settlement_note')->nullable()->after('note');
        });
        Schema::table('payments', function (Blueprint $t) {
            $t->string('note', 500)->nullable()->after('result');
            $t->foreignId('admin_id')->nullable()->after('note')->constrained('users')->nullOnDelete();
        });
        // Đơn đã 'paid' trước khi có đối soát nghĩa là đã thu đủ tổng đơn.
        DB::table('orders')->where('payment_status', 'paid')->update(['paid_amount' => DB::raw('total')]);
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('admin_id');
            $t->dropColumn('note');
        });
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn(['paid_amount', 'settlement_note']));
    }
};
