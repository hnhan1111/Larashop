<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $payments = DB::table('payments')->whereNotNull('transaction_no');
        $references = [];

        foreach ($payments->select(['id', 'transaction_no'])->lazyById() as $payment) {
            if (! ctype_digit($payment->transaction_no)) {
                continue;
            }

            $number = ltrim($payment->transaction_no, '0');
            if ($number === '' || strlen($number) > 32) {
                throw new RuntimeException('Lịch sử VNPay chứa mã giao dịch ngoài định dạng hỗ trợ.');
            }
            if (isset($references[$number])) {
                throw new RuntimeException('Lịch sử VNPay có mã giao dịch trùng sau khi chuẩn hóa.');
            }
            $references[$number] = $payment->id;
        }

        Schema::table('payments', function (Blueprint $table) {
            $table->string('vnpay_transaction_no', 32)->nullable()->unique();
            $table->timestamp('amount_reviewed_at')->nullable();
        });

        foreach ($references as $number => $id) {
            DB::table('payments')->where('id', $id)->update(['vnpay_transaction_no' => (string) $number]);
        }
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['vnpay_transaction_no']);
            $table->dropColumn(['vnpay_transaction_no', 'amount_reviewed_at']);
        });
    }
};
