<?php

namespace App\Support;

use App\Models\Order;
use App\Models\Setting;
use App\Services\PaymentGateway;
use App\Services\PayPal;

class PaymentMethods
{
    /** Phương thức của đơn online (admin bật/tắt được) */
    public const LABELS = ['cash' => 'Tiền mặt', 'bank' => 'Chuyển khoản', 'momo' => 'Ví MoMo', 'vnpay' => 'VNPay', 'paypal' => 'PayPal'];

    /** Mô tả ngắn dưới mỗi lựa chọn ở checkout */
    public const HINTS = [
        'cash'   => 'Thanh toán khi nhận món',
        'bank'   => 'Quét mã VietQR bằng app ngân hàng sau khi đặt',
        'momo'   => 'Chuyển sang ví MoMo để thanh toán ngay',
        'vnpay'  => 'Thẻ ATM / Visa / QR qua cổng VNPay',
        'paypal' => 'Thanh toán qua PayPal sau khi đặt (quy đổi USD)',
    ];

    /** Phương thức tại quầy POS; 'card' chỉ có ở quầy nên không nằm trong LABELS (không hiện ở checkout online) */
    public const POS_LABELS = ['cash' => 'Tiền mặt', 'bank' => 'Chuyển khoản', 'card' => 'Thẻ ngân hàng'];

    /** Tên hiển thị cho mọi phương thức (online + POS) */
    public static function label(?string $key): string
    {
        return (self::LABELS + self::POS_LABELS)[$key] ?? (string) $key;
    }

    /**
     * Các phương thức admin đang bật (chưa cài đặt gì = bật hết).
     * Chuyển khoản cần số tài khoản trong .env; MoMo/VNPay cần khoá cổng (hoặc đang chạy trang thanh toán thử);
     * PayPal cần Client ID/Secret.
     */
    public static function enabled(): array
    {
        return array_values(array_filter(
            array_keys(self::LABELS),
            fn ($key) => (string) Setting::get("payment_{$key}", '1') === '1' && self::ready($key)
        ));
    }

    private static function ready(string $key): bool
    {
        return match ($key) {
            'bank'          => (bool) config('services.bank.account'),
            'momo', 'vnpay' => PaymentGateway::available($key),
            'paypal'        => PayPal::configured(),
            default         => true,
        };
    }

    /** Nội dung chuyển khoản: chỉ chữ + số để app ngân hàng nào cũng giữ nguyên, quản lý dò theo mã đơn */
    public static function transferNote(Order $order): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper($order->order_code));
    }

    /** Ảnh VietQR (img.vietqr.io): quét bằng app ngân hàng là điền sẵn số tiền + nội dung */
    public static function vietQrUrl(Order $order): string
    {
        $bank = config('services.bank');

        return "https://img.vietqr.io/image/{$bank['id']}-{$bank['account']}-compact2.png?" . http_build_query([
            'amount'      => (int) $order->total,
            'addInfo'     => self::transferNote($order),
            'accountName' => $bank['holder'],
        ]);
    }

    /** Link VietQR chưa có số tiền/nội dung (null khi chưa cấu hình tài khoản); POS tự nối amount + addInfo bằng JS */
    public static function vietQrBase(): ?string
    {
        $bank = config('services.bank');
        if (! $bank['account']) {
            return null;
        }

        return "https://img.vietqr.io/image/{$bank['id']}-{$bank['account']}-compact2.png?"
            . http_build_query(['accountName' => $bank['holder']]);
    }
}
