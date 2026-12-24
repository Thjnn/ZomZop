<?php

namespace App\Services;

use App\Models\Order;
use App\Support\OrderMails;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Thanh toán online qua MoMo / VNPay.
 *
 * - Có khoá trong .env (VNPAY_*, MOMO_*) → chuyển khách sang cổng thật (sandbox hoặc production).
 * - VNPay chưa có khoá mà có tài khoản ngân hàng (BANK_*) → trang quét mã QR của ZomZop,
 *   quản lý xác nhận khi tiền về (không tự đánh dấu đã trả vì không có cổng nào báo kết quả).
 * - Không có gì cả → ẩn phương thức.
 *
 * Mã giao dịch gửi cổng = "{id đơn}T{unix time}": mỗi lần bấm thanh toán lại là một mã mới
 * (cổng không nhận trùng mã), đọc lại id đơn bằng (int).
 */
class PaymentGateway
{
    public const ONLINE = ['momo', 'vnpay'];

    public static function configured(string $method): bool
    {
        return match ($method) {
            'vnpay' => filled(config('services.vnpay.tmn_code')) && filled(config('services.vnpay.hash_secret')),
            'momo'  => filled(config('services.momo.partner_code')) && filled(config('services.momo.access_key')) && filled(config('services.momo.secret_key')),
            default => false,
        };
    }

    /** VNPay đang chạy bằng trang quét mã QR ngân hàng (chưa có khoá cổng) */
    public static function usesQr(string $method): bool
    {
        return $method === 'vnpay' && !self::configured($method) && filled(config('services.bank.account'));
    }

    /** Khách chọn được phương thức này ở checkout */
    public static function available(string $method): bool
    {
        return self::configured($method) || self::usesQr($method);
    }

    /** Đơn còn chờ trả tiền online (chưa trả, chưa huỷ) */
    public static function awaitingPayment(Order $order): bool
    {
        return in_array($order->payment_method, self::ONLINE, true)
            && !$order->isPaid() && $order->status !== 'cancelled';
    }

    /** Link chuyển khách sang trang thanh toán */
    public function checkoutUrl(Order $order, string $ip): string
    {
        if (self::usesQr($order->payment_method)) {
            return route('payment.qr', $order);
        }

        return $order->payment_method === 'vnpay' ? $this->vnpayUrl($order, $ip) : $this->momoLinks($order)['payUrl'];
    }

    /**
     * Kiểm tra dữ liệu cổng gửi về (return URL hoặc IPN).
     * Trả null khi sai chữ ký; ngược lại ['order_id', 'amount', 'success'].
     */
    public function verify(string $method, array $data): ?array
    {
        return match ($method) {
            'vnpay' => $this->verifyVnpay($data),
            'momo'  => $this->verifyMomo($data),
            default => null,
        };
    }

    /**
     * Ghi nhận đã trả tiền. Chỉ nhận khi đúng số tiền, đơn chưa trả và chưa huỷ.
     * Khoá dòng vì return URL và IPN có thể tới cùng lúc.
     */
    public function markPaid(int $orderId, int $amount, string $method): ?Order
    {
        return DB::transaction(function () use ($orderId, $amount, $method) {
            $order = Order::whereKey($orderId)->lockForUpdate()->first();
            if (!$order || $order->payment_method !== $method) {
                return null;
            }
            if ($order->isPaid()) {
                return $order;
            }
            if ($order->status === 'cancelled' || $amount !== (int) $order->total) {
                Log::warning('Thanh toán online không khớp đơn', ['order' => $order->order_code, 'amount' => $amount, 'status' => $order->status]);

                return null;
            }

            $order->update(['payment_status' => 'paid', 'paid_at' => now()]);
            OrderMails::send($order, 'paid');

            return $order;
        });
    }

    // ── VNPay (API v2.1.0) ──

    private function vnpayUrl(Order $order, string $ip): string
    {
        $now    = now('Asia/Ho_Chi_Minh');
        $params = [
            'vnp_Version'    => '2.1.0',
            'vnp_Command'    => 'pay',
            'vnp_TmnCode'    => config('services.vnpay.tmn_code'),
            'vnp_Amount'     => (int) $order->total * 100, // VNPay tính theo đơn vị 1/100 đồng
            'vnp_CurrCode'   => 'VND',
            'vnp_TxnRef'     => $order->id . 'T' . time(),
            'vnp_OrderInfo'  => 'Thanh toan don ' . $order->order_code,
            'vnp_OrderType'  => 'other',
            'vnp_Locale'     => 'vn',
            'vnp_ReturnUrl'  => route('payment.return', 'vnpay'),
            'vnp_IpAddr'     => $ip,
            'vnp_CreateDate' => $now->format('YmdHis'),
            'vnp_ExpireDate' => $now->copy()->addMinutes(15)->format('YmdHis'),
        ];
        $query = $this->vnpayQuery($params);

        return config('services.vnpay.url') . '?' . $query . '&vnp_SecureHash=' . hash_hmac('sha512', $query, config('services.vnpay.hash_secret'));
    }

    /** Chuỗi ký của VNPay: sắp xếp theo khoá, urlencode cả khoá và giá trị */
    private function vnpayQuery(array $params): string
    {
        ksort($params);

        return implode('&', array_map(fn ($k, $v) => urlencode($k) . '=' . urlencode((string) $v), array_keys($params), $params));
    }

    private function verifyVnpay(array $data): ?array
    {
        $hash   = (string) ($data['vnp_SecureHash'] ?? '');
        $params = array_filter($data, fn ($k) => str_starts_with($k, 'vnp_') && !in_array($k, ['vnp_SecureHash', 'vnp_SecureHashType'], true), ARRAY_FILTER_USE_KEY);
        $secret = (string) config('services.vnpay.hash_secret');

        if ($secret === '' || $hash === '' || !hash_equals(hash_hmac('sha512', $this->vnpayQuery($params), $secret), strtolower($hash))) {
            return null;
        }

        return [
            'order_id' => (int) ($params['vnp_TxnRef'] ?? 0),
            'amount'   => intdiv((int) ($params['vnp_Amount'] ?? 0), 100),
            'success'  => ($params['vnp_ResponseCode'] ?? '') === '00' && ($params['vnp_TransactionStatus'] ?? '') === '00',
        ];
    }

    // ── MoMo (captureWallet v2) ──

    /**
     * Tạo giao dịch MoMo. payUrl = trang thanh toán của MoMo (có mã QR), deeplink = mở thẳng app MoMo trên điện thoại
     * (null khi MoMo không trả về).
     */
    public function momoLinks(Order $order): array
    {
        $c    = config('services.momo');
        $body = [
            'partnerCode' => $c['partner_code'],
            'requestId'   => $order->id . 'R' . time(),
            'amount'      => (int) $order->total,
            'orderId'     => $order->id . 'T' . time(),
            'orderInfo'   => 'Thanh toan don ' . $order->order_code,
            'redirectUrl' => route('payment.return', 'momo'),
            'ipnUrl'      => route('payment.ipn', 'momo'),
            'extraData'   => '',
            'requestType' => 'captureWallet',
            'lang'        => 'vi',
        ];
        $raw = "accessKey={$c['access_key']}&amount={$body['amount']}&extraData={$body['extraData']}&ipnUrl={$body['ipnUrl']}"
            . "&orderId={$body['orderId']}&orderInfo={$body['orderInfo']}&partnerCode={$body['partnerCode']}"
            . "&redirectUrl={$body['redirectUrl']}&requestId={$body['requestId']}&requestType={$body['requestType']}";
        $body['signature'] = hash_hmac('sha256', $raw, $c['secret_key']);

        $res = Http::timeout(15)->post($c['endpoint'], $body);
        if (!$res->successful() || (int) $res->json('resultCode', -1) !== 0 || !$res->json('payUrl')) {
            Log::warning('MoMo không tạo được giao dịch', ['order' => $order->order_code, 'response' => $res->json() ?? $res->body()]);

            throw new RuntimeException((string) ($res->json('message') ?: 'MoMo không phản hồi'));
        }

        $deeplink = (string) $res->json('deeplink');

        return [
            'payUrl'   => $res->json('payUrl'),
            'deeplink' => str_starts_with($deeplink, 'momo') ? $deeplink : null,
        ];
    }

    private function verifyMomo(array $data): ?array
    {
        $c   = config('services.momo');
        $get = fn ($k) => (string) ($data[$k] ?? '');
        // Thứ tự khoá theo tài liệu MoMo (a→z), accessKey lấy từ cấu hình chứ không từ dữ liệu gửi về
        $keys = ['amount', 'extraData', 'message', 'orderId', 'orderInfo', 'orderType', 'partnerCode', 'payType', 'requestId', 'responseTime', 'resultCode', 'transId'];
        $raw  = 'accessKey=' . $c['access_key'] . '&' . implode('&', array_map(fn ($k) => $k . '=' . $get($k), $keys));

        if (blank($c['secret_key']) || $get('signature') === '' || !hash_equals(hash_hmac('sha256', $raw, $c['secret_key']), $get('signature'))) {
            return null;
        }

        return [
            'order_id' => (int) $get('orderId'),
            'amount'   => (int) $get('amount'),
            'success'  => $get('resultCode') === '0',
        ];
    }
}
