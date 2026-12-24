<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            BranchSeeder::class,                // 1. branches (không phụ thuộc gì)
            ShiftSeeder::class,                 // 2. shifts (cần branch_id)
            UserSeeder::class,                  // 3. users (cần branch_id)
            SalaryConfigSeeder::class,          // 4. cần user_id
            CategorySeeder::class,              // 5. categories (không phụ thuộc gì)
            MenuItemSeeder::class,              // 6. menu_items (cần category_id)
            BranchMenuItemSeeder::class,        // 7. cần branch_id + menu_item_id
            MenuItemImageSeeder::class,         // 8. cần menu_item_id
            MenuItemToppingSeeder::class,       // 8b. topping theo món (cần menu_item_id)
            CouponSeeder::class,                // 9. coupons (không phụ thuộc gì)
            CustomerCouponSeeder::class,        // 9b. mã freeship / hỏa tốc / giảm món còn hạn
            BannerSeeder::class,                // 10. banners (không phụ thuộc gì)
            SettingSeeder::class,               // 11. độc lập
            AttendanceSeeder::class,            // 12. cần user_id + branch_id + shift_id
            PayrollSeeder::class,               // 13. cần user + attendance + salary_config
            FavoriteSeeder::class,              // 14. cần user_id + menu_item_id
            OrderSeeder::class,                 // 15. cần user + branch + menu_item
            OrderHistorySeeder::class,          // 16. cần order_id + user_id
            ReviewSeeder::class,                // 17. cần order completed + user_id + branch_id
            CouponNotificationSeeder::class,    // 18. cần user_id + coupon_id
            CouponUsageSeeder::class,           // 19. cần order completed + coupon_id + user_id
            DailySalesSummarySeeder::class,     // 20
            SalesPredictionSeeder::class,       // 21
            AddressSeeder::class,               // 22. cần user_id (customer)
            ChatbotKeywordSeeder::class,        // 23. cần categories (link thực đơn)
            DemoRatingSeeder::class,            // 24. đánh giá demo cho sao thẻ món, món Bán chạy + ưu đãi đầu bếp mỗi chi nhánh
            DemoActivitySeeder::class,          // 25. chấm công + đơn hàng từ đầu tháng của 2 tháng trước tới hôm nay (lịch chấm công, dashboard, báo cáo)
        ]);
    }
}
