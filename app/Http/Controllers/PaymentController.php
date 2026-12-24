<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\PaymentGateway;
use App\Support\PaymentMethods;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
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
            // Điện thoại: trang trung gian tự nhảy sang app MoMo; máy tính: trang MoMo có mã QR để quét
            if ($order->payment_method === 'momo' && preg_match('/Android|iPhone|iPad|Mobile/i', (string) $request->userAgent())) {
                $links = $this->gateway->momoLinks($order);

                return $links['deeplink']
                    ? response()->view('checkout.momo-app', compact('order', 'links'))
                    : redirect()->away($links['payUrl']);
            }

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

    /** Trang quét mã QR ngân hàng (VNPay chưa có khoá cổng) */
    public function qr(Request $request, Order $order)
    {
        $this->ensureOwnOrder($request, $order);
        if (!PaymentGateway::awaitingPayment($order) || !PaymentGateway::usesQr($order->payment_method) || $order->payment_reported_at) {
            return redirect()->route('order.success', $order->order_code);
        }

        $others = array_values(array_diff(PaymentMethods::enabled(), [$order->payment_method]));

        return view('checkout.qr-payment', compact('order', 'others'));
    }

    /** Khách bấm "Tôi đã chuyển khoản xong": chỉ ghi lời báo, đơn thành "đã trả" khi quản lý thấy tiền về */
    public function qrReport(Request $request, Order $order)
    {
        $this->ensureOwnOrder($request, $order);
        $ok = $this->updateQrOrder($order, ['payment_reported_at' => now()]);

        return redirect()->route('order.success', $order->order_code)->with($ok ? 'success' : 'error', $ok
            ? 'Đã ghi nhận. Cửa hàng sẽ xác nhận đơn ngay khi nhận được tiền.'
            : 'Trạng thái đơn vừa thay đổi, vui lòng xem lại.');
    }

    /** "Chọn phương thức khác" ở trang QR: chỉ đơn QR mới đổi được, vì chưa có giao dịch nào mở ở cổng ngoài */
    public function changeMethod(Request $request, Order $order)
    {
        $this->ensureOwnOrder($request, $order);
        $data = $request->validate(
            ['payment_method' => ['required', Rule::in(PaymentMethods::enabled())]],
            ['payment_method.*' => 'Phương thức thanh toán này đang tạm ngưng, vui lòng chọn cách khác.'],
        );

        if (!$this->updateQrOrder($order, ['payment_method' => $data['payment_method']])) {
            return redirect()->route('order.success', $order->order_code)->with('error', 'Trạng thái đơn vừa thay đổi, vui lòng xem lại.');
        }

        return match ($data['payment_method']) {
            'momo', 'vnpay' => redirect()->route('payment.pay', $order),
            'paypal'        => redirect()->route('paypal.start', $order->order_code),
            default         => redirect()->route('order.success', $order->order_code)->with('success', 'Đã đổi phương thức thanh toán.'),
        };
    }

    /** Cập nhật đơn QR còn chờ trả tiền; khoá dòng để không giẫm lên lúc quản lý xác nhận / huỷ đơn */
    private function updateQrOrder(Order $order, array $values): bool
    {
        return DB::transaction(function () use ($order, $values) {
            $fresh = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (!PaymentGateway::awaitingPayment($fresh) || !PaymentGateway::usesQr($fresh->payment_method) || $fresh->payment_reported_at) {
                return false;
            }

            return $fresh->update($values);
        });
    }
}
