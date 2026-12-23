<?php

namespace App\Support;

use App\Mail\OrderMail;
use App\Models\Order;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Gửi thư đơn hàng cho khách. Lỗi thư chỉ ghi log, không bao giờ làm hỏng việc đặt hàng / đổi trạng thái */
class OrderMails
{
    public static function send(Order $order, string $kind): void
    {
        $user = $order->user;
        // Chỉ đơn online của khách đã xác thực email (đơn POS ghi user_id = nhân viên bán)
        if ($order->isPos() || !$user || $user->role !== 'customer' || !$user->hasVerifiedEmail()) {
            return;
        }

        try {
            Mail::to($user)->queue(new OrderMail($order, $kind));
        } catch (Throwable $e) {
            Log::warning('Không xếp hàng được thư đơn hàng', ['order' => $order->order_code, 'kind' => $kind, 'error' => $e->getMessage()]);
        }
    }
}
