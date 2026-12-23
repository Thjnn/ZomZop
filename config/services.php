<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Tài khoản nhận chuyển khoản (VietQR). BANK_ID là mã ngân hàng theo vietqr.io, vd vcb
    'bank' => [
        'id'      => env('BANK_ID'),
        'name'    => env('BANK_NAME'),
        'account' => env('BANK_ACCOUNT_NUMBER'),
        'holder'  => env('BANK_ACCOUNT_HOLDER'),
    ],

    // Cổng VNPay (sandbox: đăng ký tại sandbox.vnpayment.vn/devreg để lấy TMN code + hash secret)
    'vnpay' => [
        'tmn_code'    => env('VNPAY_TMN_CODE'),
        'hash_secret' => env('VNPAY_HASH_SECRET'),
        'url'         => env('VNPAY_URL', 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html'),
    ],

    // Ví MoMo (môi trường test: developers.momo.vn → mục "Thông tin test")
    'momo' => [
        'partner_code' => env('MOMO_PARTNER_CODE'),
        'access_key'   => env('MOMO_ACCESS_KEY'),
        'secret_key'   => env('MOMO_SECRET_KEY'),
        'endpoint'     => env('MOMO_ENDPOINT', 'https://test-payment.momo.vn/v2/gateway/api/create'),
    ],

    // Chưa có khoá MoMo/VNPay thì dùng trang thanh toán thử để demo luồng. Mặc định chỉ bật trên máy dev (APP_ENV=local)
    'payment_demo' => (bool) env('PAYMENT_DEMO', env('APP_ENV') === 'local'),

    // PayPal (REST Orders v2). Để trống CLIENT_ID/SECRET = tắt phương thức PayPal.
    // PayPal không nhận VND: đơn được quy đổi sang USD theo VND_PER_USD (chỉ để thanh toán thử).
    'paypal' => [
        'client_id'   => env('PAYPAL_CLIENT_ID'),
        'secret'      => env('PAYPAL_SECRET'),
        'mode'        => env('PAYPAL_MODE', 'sandbox'), // sandbox | live
        'vnd_per_usd' => (int) env('PAYPAL_VND_PER_USD', 25000),
    ],

    // Đăng nhập bằng Google / Facebook. Chưa điền client_id thì bấm nút sẽ báo chưa cấu hình.
    // URL trả về mặc định = <địa chỉ đang mở web>/auth/{google|facebook}/callback, ví dụ
    // http://localhost:8000/auth/google/callback; phải khai báo y hệt trong Google Cloud Console / Meta for Developers.
    // Muốn ép cố định một URL thì điền GOOGLE_REDIRECT_URI / FACEBOOK_REDIRECT_URI.
    'google' => [
        'client_id'     => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect'      => env('GOOGLE_REDIRECT_URI'),
    ],

    'facebook' => [
        'client_id'     => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect'      => env('FACEBOOK_REDIRECT_URI'),
    ],

    'gemini' => [
        'key'   => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.1-flash-lite'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 15), // giây; Chatbot tự giới hạn tối đa 25 giây
    ],

];
