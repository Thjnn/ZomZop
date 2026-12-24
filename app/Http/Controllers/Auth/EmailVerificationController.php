<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\EmailOtp;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Throwable;

/** Xác thực email cho khách đăng ký bằng mật khẩu */
class EmailVerificationController extends Controller
{
    /** Trang "Kiểm tra hộp thư" */
    public function notice(Request $request)
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->intended(route('home'));
        }

        return view('auth.verify-email', ['devLink' => self::devLink($request)]);
    }

    /**
     * ponytail: máy dev dùng MAIL_MAILER=log thì thư chỉ nằm trong storage/logs, không tới hộp thư
     * → hiện thẳng link xác thực để cả nhóm đăng ký thử được. Chỉ khi APP_ENV=local và mở web ngay trên máy đó:
     * qua link chia sẻ (tunnel) thì IP là của khách bên ngoài → không hiện, tránh người lạ xác thực email của người khác.
     */
    private static function devLink(Request $request): ?string
    {
        $onThisMachine = in_array($request->ip(), ['127.0.0.1', '::1'], true)
            && in_array($request->getHost(), ['localhost', '127.0.0.1'], true);
        if (!app()->isLocal() || !$onThisMachine || !in_array(config('mail.default'), ['log', 'array'], true)) {
            return null;
        }
        $user = $request->user();

        return URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id'   => $user->getKey(),
            'hash' => sha1($user->getEmailForVerification()),
        ], absolute: false);
    }

    /** Khách nhập mã OTP 6 số trong thư */
    public function verifyCode(Request $request)
    {
        $user = $request->user();
        if ($user->hasVerifiedEmail()) {
            return redirect()->intended(route('home'));
        }

        $request->merge(['code' => EmailOtp::clean($request->code)]);
        $request->validate(['code' => 'required|digits:6'], [
            'code.required' => 'Vui lòng nhập mã xác thực.',
            'code.digits'   => 'Mã xác thực gồm 6 chữ số.',
        ]);

        if ($error = EmailOtp::check($user->email, EmailOtp::VERIFY, $request->code)) {
            return back()->withErrors(['code' => $error]);
        }
        if (!$this->markVerified($user)) {
            return back()->withErrors(['code' => 'Email tài khoản vừa thay đổi. Hãy dùng mã gửi tới email mới.']);
        }

        return redirect()->intended(route('home'))->with('success', 'Đã xác thực email thành công. Bạn có thể đặt hàng ngay!');
    }

    /**
     * Chỉ đánh dấu khi email trong DB vẫn là email vừa kiểm tra: khách gửi "đổi email" cùng lúc với "nhập mã"
     * thì email mới (có thể của người khác) không được xác thực ké. Trả false khi email đã đổi.
     */
    private function markVerified(User $user): bool
    {
        return DB::transaction(function () use ($user) {
            // So email bằng PHP sau khi khoá dòng, không so trong SQL: MySQL coi "án@" và "an@" là một
            $fresh = User::whereKey($user->id)->lockForUpdate()->first();
            if (!$fresh || $fresh->email !== $user->email) {
                return false;
            }
            if (!$fresh->hasVerifiedEmail() && $fresh->markEmailAsVerified()) {
                event(new Verified($fresh));
            }

            return true;
        });
    }

    /**
     * Link trong thư (đã ký, hết hạn sau 60 phút). Không bắt đăng nhập: khách hay mở thư trên điện thoại.
     * hash = sha1(email) để link cũ hết tác dụng khi khách đổi email.
     */
    public function verify(Request $request, int $id, string $hash)
    {
        $user = User::find($id);
        if (!$user || !hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return redirect()->route('login')->withErrors(['email' => 'Link xác thực không hợp lệ hoặc email đã thay đổi. Vui lòng gửi lại thư.']);
        }

        if (!$this->markVerified($user)) {
            return redirect()->route('login')->withErrors(['email' => 'Email tài khoản vừa thay đổi. Hãy dùng thư gửi tới email mới.']);
        }

        $message = 'Đã xác thực email thành công. Bạn có thể đặt hàng ngay!';

        return $request->user()?->is($user)
            ? redirect()->intended(route('home'))->with('success', $message)
            : redirect()->route('login')->with('success', $message . ' Vui lòng đăng nhập.');
    }

    /** Gửi lại thư */
    public function send(Request $request)
    {
        $user = $request->user();
        if ($user->hasVerifiedEmail()) {
            return redirect()->intended(route('home'));
        }

        return self::sendTo($user)
            ? back()->with('success', 'Đã gửi mã mới, bạn kiểm tra hộp thư nhé. Mã cũ không còn dùng được.')
            : back()->withErrors(['email' => 'Chưa gửi được thư lúc này, bạn thử lại sau ít phút nhé.']);
    }

    /** Gửi thư xác thực; máy chủ thư lỗi thì ghi log chứ không làm hỏng việc đăng ký / sửa hồ sơ */
    public static function sendTo(User $user): bool
    {
        try {
            $user->sendEmailVerificationNotification();

            return true;
        } catch (Throwable $e) {
            Log::warning('Không gửi được thư xác thực email', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return false;
        }
    }
}
