<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Mã OTP 6 số gửi qua email, dùng cho xác thực email (VERIFY) và quên mật khẩu (RESET).
 * Mỗi thư một mã mới, mã cũ hết tác dụng. Chỉ lưu bản băm trong cache (gắn với email + mục đích,
 * nên đổi email hoặc đem mã của việc này dùng cho việc kia đều vô hiệu), dùng xong thì xoá.
 */
class EmailOtp
{
    public const VERIFY = 'verify';
    public const RESET  = 'reset';

    public const MINUTES = 10;

    /**
     * Nhập sai tối đa ngần này lần trong MINUTES phút; gửi lại mã KHÔNG được tính lại từ đầu (chống dò mã).
     * ponytail: đếm theo email nên người lạ cố tình nhập sai có thể làm chủ email phải chờ 10 phút.
     */
    public const MAX_TRIES = 5;

    /** Tạo mã mới để đưa vào thư */
    public static function issue(string $email, string $purpose): string
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put(self::key($email, $purpose), self::hash($email, $purpose, $code), now()->addMinutes(self::MINUTES));

        return $code;
    }

    /** Trả null khi đúng mã, ngược lại là câu báo lỗi. Email không có tài khoản cũng báo y hệt để không ai dò được */
    public static function check(string $email, string $purpose, string $code): ?string
    {
        $key   = self::key($email, $purpose);
        $tries = $key . ':tries'; // khoá riêng: RateLimiter lưu chung kho cache, trùng tên sẽ đè mất mã

        // Đếm trước khi so mã: gửi nhiều request cùng lúc cũng không vượt được số lần cho phép
        if (RateLimiter::hit($tries, self::MINUTES * 60) > self::MAX_TRIES) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($tries) / 60));

            return "Bạn đã nhập sai quá nhiều lần. Vui lòng thử lại sau {$minutes} phút.";
        }

        if (!hash_equals((string) Cache::get($key), self::hash($email, $purpose, $code))) {
            return 'Mã không đúng hoặc đã hết hạn. Hãy dùng mã trong thư mới nhất, hoặc bấm "Gửi lại mã".';
        }

        Cache::forget($key);
        RateLimiter::clear($tries);

        return null;
    }

    /** Khách hay dán mã kèm khoảng trắng ("123 456") */
    public static function clean(mixed $code): string
    {
        return is_string($code) ? preg_replace('/\s+/', '', $code) : '';
    }

    private static function key(string $email, string $purpose): string
    {
        return "email-otp:{$purpose}:" . sha1(strtolower($email));
    }

    private static function hash(string $email, string $purpose, string $code): string
    {
        return hash_hmac('sha256', $purpose . '|' . strtolower($email) . '|' . $code, (string) config('app.key'));
    }
}
