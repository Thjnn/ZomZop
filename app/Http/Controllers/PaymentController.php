<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\PaymentGateway;
use App\Support\PaymentMethods;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Thanh toán online MoMo / VNPay cho đơn của khách (logic cổng nằm trong App\Services\PaymentGateway) */
class PaymentController extends Controller
{
    public function __construct(private PaymentGateway $gateway) {}

    /** Chỉ đơn online của chính khách; đơn khác → 404 */
    private function ensureOwnOrder(Request $request, Order $order): void
    {
        abort_unless((int) $order->user_id === (int) $request->user()->id && !$order->isPos(), 404);
    }

    /** Chuyển khách sang cổng thanh toán (ngay sau khi đặt, hoặc bấm "Thanh toán ngay" ở trang đơn) */
    public function pay(Request $request, Order $order)
    {
        $this->ensureOwnOrder($request, $order);
        if (!PaymentGateway::awaitingPayment($order)) {
            return redirect()->route('orders.show', $order);
        }

        try {
            return redirect()->away($this->gateway->checkoutUrl($order, (string) $request->ip()));
        } catch (Throwable $e) {
            Log::warning('Không mở được cổng thanh toán', ['order' => $order->order_code, 'error' => $e->getMessage()]);

            return redirect()->route('order.success', $order->order_code)
                ->withErrors(['payment' => 'Chưa kết nối được ' . PaymentMethods::label($order->payment_method) . ', bạn thử lại sau ít phút nhé.']);
        }
    }

    /** Cổng chuyển khách về sau khi thanh toán (có chữ ký nên không cần đăng nhập để xác nhận) */
    public function return(Request $request, string $method)
    {
        $result = $this->gateway->verify($method, $request->query());
        $order  = $result ? Order::find($result['order_id']) : null;
        if (!$order) {
            return redirect()->route('home')->with('error', 'Dữ liệu thanh toán không hợp lệ.');
        }

        if ($result['success'] && $this->gateway->markPaid($order->id, $result['amount'], $method)) {
            return redirect()->route('order.success', $order->order_code)->with('success', 'Thanh toán thành công!');
        }

        return redirect()->route('order.success', $order->order_code)
            ->withErrors(['payment' => 'Thanh toán chưa thành công. Bạn có thể bấm "Thanh toán ngay" để thử lại.']);
    }

    /** Cổng báo kết quả trực tiếp cho máy chủ (khách lỡ đóng trình duyệt trước khi quay về vẫn ghi nhận được) */
    public function ipn(Request $request, string $method)
    {
        $result = $this->gateway->verify($method, $request->all());
        $paid   = $result && $result['success'] && $this->gateway->markPaid($result['order_id'], $result['amount'], $method);

        if ($method === 'momo') {
            return response()->noContent(); // MoMo chỉ cần HTTP 204
        }

        return response()->json(match (true) {
            !$result => ['RspCode' => '97', 'Message' => 'Invalid signature'],
            $paid || !$result['success'] => ['RspCode' => '00', 'Message' => 'Confirm Success'],
            default  => ['RspCode' => '04', 'Message' => 'Invalid amount or order'],
        });
    }

    /** Trang thanh toán thử (chưa có khoá MoMo/VNPay) */
    public function demo(Request $request, Order $order)
    {
        $this->ensureOwnOrder($request, $order);
        abort_unless(PaymentGateway::isDemo($order->payment_method), 404);
        if (!PaymentGateway::awaitingPayment($order)) {
            return redirect()->route('orders.show', $order);
        }

        return view('checkout.payment-demo', compact('order'));
    }

    public function demoComplete(Request $request, Order $order)
    {
        $this->ensureOwnOrder($request, $order);
        abort_unless(PaymentGateway::isDemo($order->payment_method), 404);
        $request->validate(['result' => 'required|in:success,cancel']);

        if ($request->result === 'success' && $this->gateway->markPaid($order->id, (int) $order->total, $order->payment_method)) {
            return redirect()->route('order.success', $order->order_code)->with('success', 'Thanh toán thành công!');
        }

        return redirect()->route('order.success', $order->order_code)
            ->withErrors(['payment' => 'Bạn đã huỷ thanh toán. Bấm "Thanh toán ngay" để thử lại.']);
    }
}
