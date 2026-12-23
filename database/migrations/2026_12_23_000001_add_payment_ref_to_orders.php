<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Mã giao dịch cổng thanh toán (PayPal order id) để đối chiếu khi khách quay về + thời điểm đã trả tiền
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('payment_ref', 100)->nullable()->after('payment_status');
            $table->timestamp('paid_at')->nullable()->after('payment_ref');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['payment_ref', 'paid_at']);
        });
    }
};
