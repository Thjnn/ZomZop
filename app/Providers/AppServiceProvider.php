<?php

namespace App\Providers;

use App\Models\User;
use App\Support\SavedCart;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Event;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Máy chấm công khuôn mặt: chặn dò thử descriptor bằng cách gọi API liên tục
        RateLimiter::for('kiosk', fn (Request $request) => [
            Limit::perMinute(20)->by('kiosk-device:' . $request->header('X-Kiosk-Token')),
            Limit::perMinute(30)->by('kiosk-ip:' . $request->ip()),
        ]);

        // Chạy qua tunnel (APP_URL https): cloudflared chuyển tiếp với Host = localhost:8000,
        // nên phải ép mọi link/redirect theo APP_URL, không thì đăng nhập FB/GG xong bị đá về localhost
        if (str_starts_with(config('app.url'), 'https://')) {
            URL::forceRootUrl(config('app.url'));
            URL::forceScheme('https');
        }

        // Thư xác thực email: link ký trên đường dẫn tương đối (qua tunnel, web nhận request với tên máy nội bộ
        // khác link https), thư viết tiếng Việt
        VerifyEmail::createUrlUsing(fn ($user) => self::mailUrl(URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id'   => $user->getKey(),
            'hash' => sha1($user->getEmailForVerification()),
        ], absolute: false)));
        VerifyEmail::toMailUsing(fn ($user, string $url) => (new MailMessage)
            ->subject('Xác thực email tài khoản ZomZop')
            ->view('emails.verify-email', ['url' => $url, 'user' => $user]));

        // Thư quên mật khẩu: link theo APP_URL (không theo header Host) + giao diện tiếng Việt
        ResetPassword::toMailUsing(fn ($user, string $token) => (new MailMessage)
            ->subject('Đặt lại mật khẩu ZomZop')
            ->view('emails.reset-password', ['user' => $user, 'url' => self::mailUrl(
                route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false)
            )]));

        // Đăng nhập (mật khẩu, Google/Facebook, cookie "ghi nhớ") → lấy lại giỏ đã lưu
        Event::listen(Login::class, function (Login $event) {
            if ($event->user instanceof User) {
                SavedCart::restore($event->user);
            }
        });

        // Chatbot: mỗi khách tối đa 10 tin/phút (tiết kiệm quota Gemini)
        RateLimiter::for('chatbot', fn (Request $request) => Limit::perMinute(10)->by('chatbot:' . ($request->user()?->id ?? $request->ip())));
    }

    /**
     * Link gửi trong thư: gắn đường dẫn đã ký vào APP_URL, không lấy theo header Host của request
     * (kẻ gian giả Host thì link trong thư nạn nhân trỏ về máy của chúng, lộ chữ ký).
     */
    public static function mailUrl(string $relativePath): string
    {
        return rtrim(config('app.url'), '/') . $relativePath;
    }
}
