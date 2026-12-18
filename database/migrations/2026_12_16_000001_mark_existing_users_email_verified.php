<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Từ nay khách đăng ký bằng mật khẩu phải xác thực email mới đặt hàng được.
// Tài khoản có từ trước khi thêm tính năng này coi như đã xác thực, để không ai bị chặn đột ngột.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereNull('email_verified_at')
            ->update(['email_verified_at' => DB::raw('COALESCE(created_at, CURRENT_TIMESTAMP)')]);
    }

    public function down(): void
    {
        // Không hoàn tác: không phân biệt được tài khoản nào được đánh dấu ở đây
    }
};
