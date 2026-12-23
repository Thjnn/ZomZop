<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\PayPal;
use App\Support\PaymentMethods;
use Illuminate\Http\Request;

class PayPalController extends Controller
{
    /** Chỉ chủ đơn (khách đang đăng nhập) mới được thao tác */
    private function ownOrder(string $orderCode): Order
    {
        return Order::where('order_code', $orderCode)->where('user_id', auth()->id())->firstOrFail();
    }

    /** Tạo giao dịch PayPal rồi chuyển khách sang trang duyệt thanh toán */
    public function start(string $orderCode)
    {
        $order = $this->ownOrder($orderCode);

        if ($order->isPaid()) {
            return redirect()->route('order.success', $order->order_code)->with('success', 'Đơn hàng đã được thanh toán.');
        }
        if ($order->isCancelled()) {
            return redirect()->route('order.success', $order->order_code)->with('error', 'Đơn hàng đã huỷ, không thể thanh toán.');
        }

        // Cho phép đổi sang PayPal ở bước thanh toán (giống Ecommerce_B6), nhưng chỉ khi admin đang bật PayPal
        if ($order->payment_method !== 'paypal') {
            if (!in_array('paypal', PaymentMethods::enabled(), true)) {
                return redirect()->route('order.success', $order->order_code)->with('error', 'PayPal đang tạm ngưng.');
            }
            $order->update(['payment_method' => 'paypal']);
        }

        $result = PayPal::createOrder($order);
        if (! $result['ok']) {
            return redirect()->route('order.success', $order->order_code)->with('error', $result['message']);
        }
        $order->update(['payment_ref' => $result['id']]);

        return redirect()->away($result['approve_url']);
    }

    /** PayPal chuyển khách về sau khi duyệt: thu tiền và cập nhật đơn */
    public function capture(Request $request, string $orderCode)
    {
        $order = $this->ownOrder($orderCode);
        $token = (string) $request->query('token', '');

        if ($order->isPaid()) {
            return redirect()->route('order.success', $order->order_code)->with('success', 'Đơn hàng đã được thanh toán.');
        }
        if ($order->isCancelled()) {
            return redirect()->route('order.success', $order->order_code)
                ->with('error', 'Đơn hàng đã huỷ, không thể thanh toán. Nếu bạn đã bị trừ tiền, vui lòng liên hệ hỗ trợ.');
        }
        // Chống giả mạo: token phải là giao dịch hệ thống tạo cho chính đơn này
        if ($token === '' || $token !== (string) $order->payment_ref) {
            return redirect()->route('order.success', $order->order_code)->with('error', 'Giao dịch PayPal không hợp lệ cho đơn này.');
        }

        $result = PayPal::capture($order);
        if ($result['paid']) {
            Order::whereKey($order->id)->where('payment_status', '!=', 'paid')->update([
                'payment_status' => 'paid',
                'paid_at' => now(),
            ]);

            return redirect()->route('order.success', $order->order_code)->with('success', $result['message']);
        }

        return redirect()->route('order.success', $order->order_code)->with('error', $result['message']);
    }

    /** Khách bấm "Cancel and return" trên PayPal: chưa thu tiền, giữ đơn để thanh toán lại */
    public function cancel(string $orderCode)
    {
        $order = $this->ownOrder($orderCode);

        return redirect()->route('order.success', $order->order_code)
            ->with('error', 'Bạn đã huỷ thanh toán PayPal. Đơn hàng vẫn được giữ, bạn có thể thanh toán lại.');
    }
}
