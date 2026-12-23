<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Cổng thanh toán PayPal (REST Orders v2), luồng giống Ecommerce_B6:
 * tạo order → chuyển khách sang trang duyệt của PayPal → khách quay về thì capture (thu tiền).
 * PayPal không nhận VND nên số tiền được quy đổi sang USD theo config services.paypal.vnd_per_usd.
 */
class PayPal
{
    public static function configured(): bool
    {
        return filled(config('services.paypal.client_id')) && filled(config('services.paypal.secret'));
    }

    public static function apiBase(): string
    {
        return config('services.paypal.mode') === 'live'
            ? 'https://api-m.paypal.com'
            : 'https://api-m.sandbox.paypal.com';
    }

    /** Tổng đơn (VND) → USD dạng chuỗi 2 số lẻ, vd "4.00" */
    public static function usd(int $vnd): string
    {
        $rate = max(1, (int) config('services.paypal.vnd_per_usd', 25000));

        return number_format(max(0.01, round($vnd / $rate, 2)), 2, '.', '');
    }

    /** Access token OAuth2; null khi sai Client ID/Secret hoặc lỗi mạng */
    private static function token(): ?string
    {
        $response = Http::asForm()
            ->withBasicAuth((string) config('services.paypal.client_id'), (string) config('services.paypal.secret'))
            ->acceptJson()
            ->timeout(20)
            ->post(self::apiBase().'/v1/oauth2/token', ['grant_type' => 'client_credentials']);

        return $response->successful() ? $response->json('access_token') : null;
    }

    /**
     * Tạo order PayPal cho đơn. Trả ['ok' => bool, 'id' => ?string, 'approve_url' => string, 'message' => string].
     */
    public static function createOrder(Order $order): array
    {
        $fail = fn (string $message) => ['ok' => false, 'id' => null, 'approve_url' => '', 'message' => $message];

        if (! self::configured()) {
            return $fail('PayPal chưa được cấu hình (PAYPAL_CLIENT_ID / PAYPAL_SECRET).');
        }
        $token = self::token();
        if (! $token) {
            return $fail('Không kết nối được PayPal, vui lòng thử lại sau.');
        }

        $payload = [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => $order->order_code,
                'custom_id' => (string) $order->id,
                // PayPal cấm trùng invoice_id -> thêm thời điểm để thanh toán lại được
                'invoice_id' => $order->order_code.'-'.now()->timestamp,
                'description' => 'Don hang '.$order->order_code.' - ZomZop',
                'amount' => ['currency_code' => 'USD', 'value' => self::usd((int) $order->total)],
            ]],
            'application_context' => [
                'brand_name' => config('app.name', 'ZomZop'),
                'user_action' => 'PAY_NOW',
                'shipping_preference' => 'NO_SHIPPING',
                'return_url' => route('paypal.return', $order->order_code),
                'cancel_url' => route('paypal.cancel', $order->order_code),
            ],
        ];

        $response = Http::withToken($token)
            ->acceptJson()
            ->timeout(20)
            ->withHeaders(['PayPal-Request-Id' => (string) Str::uuid()])
            ->post(self::apiBase().'/v2/checkout/orders', $payload);

        $links = collect($response->json('links', []));
        $approve = $links->firstWhere('rel', 'approve')['href']
            ?? $links->firstWhere('rel', 'payer-action')['href']
            ?? null;

        if (! $response->successful() || ! $response->json('id') || ! $approve) {
            return $fail('PayPal không tạo được giao dịch, vui lòng thử lại.');
        }

        return ['ok' => true, 'id' => (string) $response->json('id'), 'approve_url' => $approve, 'message' => ''];
    }

    /**
     * Thu tiền order PayPal đã được khách duyệt. Trả ['paid' => bool, 'message' => string]
     * + 'pending' => true khi PayPal còn đang xử lý; + 'retry' => true chỉ khi PayPal xác nhận chưa thu đồng nào
     * (chưa duyệt, hết hạn, bị từ chối) → mới được tạo giao dịch mới.
     * Chỉ đánh dấu đã trả khi PayPal báo COMPLETED và số tiền/loại tiền khớp đơn.
     */
    public static function capture(Order $order): array
    {
        $paypalId = (string) $order->payment_ref;
        if ($paypalId === '') {
            return ['paid' => false, 'message' => 'Đơn hàng chưa có giao dịch PayPal.'];
        }
        $token = self::token();
        if (! $token) {
            return ['paid' => false, 'message' => 'Không kết nối được PayPal, vui lòng thử lại sau.'];
        }

        $url = self::apiBase().'/v2/checkout/orders/'.rawurlencode($paypalId);
        $response = Http::withToken($token)
            ->acceptJson()
            ->timeout(20)
            // Idempotent theo từng giao dịch PayPal: F5 không trừ tiền 2 lần, thanh toán lại (giao dịch mới) không dính kết quả cũ
            ->withHeaders(['PayPal-Request-Id' => 'capture-'.$paypalId])
            ->withBody('{}', 'application/json')
            ->post($url.'/capture');

        $issues = collect($response->json('details', []))->pluck('issue')->all();

        // Lần trước đã capture rồi -> hỏi lại trạng thái order thay vì coi là lỗi
        if (in_array('ORDER_ALREADY_CAPTURED', $issues, true)) {
            $response = Http::withToken($token)->acceptJson()->timeout(20)->get($url);
        }

        $data = $response->json() ?? [];
        $capture = $data['purchase_units'][0]['payments']['captures'][0] ?? null;
        $capStatus = $capture['status'] ?? ($data['status'] ?? '');

        if (($data['status'] ?? '') === 'COMPLETED' && $capStatus === 'COMPLETED' && $capture) {
            $amountOk = ($capture['amount']['currency_code'] ?? '') === 'USD'
                && abs((float) ($capture['amount']['value'] ?? 0) - (float) self::usd((int) $order->total)) < 0.005;

            return $amountOk
                ? ['paid' => true, 'message' => 'Thanh toán PayPal thành công!']
                : ['paid' => false, 'message' => 'Số tiền PayPal thu không khớp đơn hàng, vui lòng liên hệ hỗ trợ.'];
        }

        if ($capStatus === 'PENDING' || ($data['status'] ?? '') === 'PENDING') {
            return ['paid' => false, 'pending' => true, 'message' => 'PayPal đang xử lý giao dịch, đơn hàng sẽ được cập nhật khi hoàn tất.'];
        }

        // Chỉ báo thất bại khi PayPal từ chối rõ ràng; lỗi khác giữ đơn để khách thử lại
        $declined = in_array($capStatus, ['DECLINED', 'FAILED'], true)
            || array_intersect($issues, ['INSTRUMENT_DECLINED', 'TRANSACTION_REFUSED', 'PAYEE_ACCOUNT_RESTRICTED']);
        if ($declined) {
            return ['paid' => false, 'retry' => true, 'message' => 'PayPal từ chối giao dịch. Bạn chưa bị trừ tiền, hãy thử lại hoặc chọn cách khác.'];
        }

        // Khách chưa duyệt / giao dịch hết hạn: PayPal xác nhận chưa thu tiền → được tạo giao dịch mới
        if (array_intersect($issues, ['ORDER_NOT_APPROVED', 'ORDER_EXPIRED', 'INVALID_RESOURCE_ID']) || $response->status() === 404) {
            return ['paid' => false, 'retry' => true, 'message' => 'Bạn chưa hoàn tất thanh toán PayPal.'];
        }

        // Lỗi mạng, số tiền lệch, trạng thái lạ...: không chắc đã thu hay chưa → không tạo giao dịch mới (tránh trừ 2 lần)
        return ['paid' => false, 'message' => 'Chưa xác nhận được thanh toán PayPal, vui lòng thử lại sau.'];
    }
}
