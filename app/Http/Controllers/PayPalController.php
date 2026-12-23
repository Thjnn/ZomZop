<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\PayPal;
use App\Support\OrderMails;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PayPalController extends Controller
{
    /** Chỉ đơn PayPal của chính khách đang đăng nhập (đơn tiền mặt/MoMo... không đổi sang PayPal ở đây) */
    private function ownOrder(string $orderCode): Order
    {
        return Order::where('order_code', $orderCode)->where('user_id', auth()->id())
            ->where('payment_method', 'paypal')->firstOrFail();
    }

    /**
     * Thu tiền giao dịch PayPal hiện có của đơn, trong lúc khoá dòng đơn:
     * huỷ đơn (khách hoặc quản lý) cũng khoá dòng này nên không thể vừa huỷ vừa thu tiền.
     * Trả kết quả PayPal::capture, hoặc null khi đơn đã huỷ / đã trả.
     * ponytail: chưa có webhook PayPal; giao dịch PENDING chỉ được chốt khi khách bấm thanh toán lại hoặc quay về.
     */
    private function captureLocked(Order $order): ?array
    {
        return DB::transaction(function () use ($order) {
            $fresh = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($fresh->isPaid() || $fresh->isCancelled()) {
                return null;
            }

            $result = PayPal::capture($fresh);
            if ($result['paid']) {
                $fresh->update(['payment_status' => 'paid', 'paid_at' => now()]);
                OrderMails::send($fresh, 'paid');
            }

            return $result;
        });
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

        // Đã có giao dịch cũ (khách duyệt nhưng chưa quay về, PayPal đang xử lý, lỗi mạng...) → chốt giao dịch đó trước.
        // Chỉ tạo giao dịch mới khi PayPal xác nhận giao dịch cũ chưa thu đồng nào (fail closed: tránh trừ tiền 2 lần)
        $oldRef = $order->payment_ref;
        if ($oldRef) {
            $previous = $this->captureLocked($order);
            if ($previous === null || empty($previous['retry'])) {
                $paid = $previous['paid'] ?? $order->fresh()->isPaid();

                return redirect()->route('order.success', $order->order_code)
                    ->with($paid ? 'success' : 'error', $previous['message'] ?? 'Trạng thái đơn vừa thay đổi, vui lòng xem lại.');
            }
        }

        $result = PayPal::createOrder($order);
        if (! $result['ok']) {
            return redirect()->route('order.success', $order->order_code)->with('error', $result['message']);
        }

        // Ghi mã giao dịch mới khi đơn vẫn y như lúc kiểm tra (chưa trả, chưa huỷ, chưa có ai tạo giao dịch khác)
        $saved = DB::transaction(function () use ($order, $oldRef, $result) {
            $fresh = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($fresh->isPaid() || $fresh->isCancelled() || $fresh->payment_ref !== $oldRef) {
                return false;
            }
            if ($oldRef) {
                Log::info('Thay giao dịch PayPal chưa thu tiền', ['order' => $fresh->order_code, 'old' => $oldRef, 'new' => $result['id']]);
            }
            $fresh->update(['payment_ref' => $result['id']]);

            return true;
        });
        if (! $saved) {
            return redirect()->route('order.success', $order->order_code)->with('error', 'Trạng thái đơn vừa thay đổi, vui lòng xem lại.');
        }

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
        // Chống giả mạo: token phải là giao dịch hệ thống tạo cho chính đơn này
        if ($token === '' || $token !== (string) $order->payment_ref) {
            return redirect()->route('order.success', $order->order_code)->with('error', 'Giao dịch PayPal không hợp lệ cho đơn này.');
        }

        $result = $this->captureLocked($order);
        if ($result === null) {
            $order->refresh();
            if ($order->isPaid()) {
                return redirect()->route('order.success', $order->order_code)->with('success', 'Đơn hàng đã được thanh toán.');
            }
            Log::warning('Khách duyệt PayPal cho đơn đã huỷ', ['order' => $order->order_code, 'paypal' => $order->payment_ref]);

            return redirect()->route('order.success', $order->order_code)
                ->with('error', 'Đơn hàng đã huỷ nên chưa thu tiền PayPal. Nếu bạn đã bị trừ tiền, vui lòng liên hệ hỗ trợ.');
        }

        return redirect()->route('order.success', $order->order_code)->with($result['paid'] ? 'success' : 'error', $result['message']);
    }

    /** Khách bấm "Cancel and return" trên PayPal: chưa thu tiền, giữ đơn để thanh toán lại */
    public function cancel(string $orderCode)
    {
        $order = $this->ownOrder($orderCode);

        return redirect()->route('order.success', $order->order_code)
            ->with('error', 'Bạn đã huỷ thanh toán PayPal. Đơn hàng vẫn được giữ, bạn có thể thanh toán lại.');
    }
}
