<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Throwable;

/** Quên mật khẩu: gửi link đặt lại qua email (hết hạn sau 60 phút, xem config/auth.php) */
class PasswordResetController extends Controller
{
    public function showRequest()
    {
        return view('auth.forgot-password');
    }

    public function sendLink(Request $request)
    {
        $request->validate(['email' => 'required|email|max:150'], [
            'email.required' => 'Vui lòng nhập email.',
            'email.email'    => 'Email không đúng định dạng.',
        ]);

        try {
            Password::sendResetLink($request->only('email'));
        } catch (Throwable $e) {
            Log::warning('Không gửi được thư đặt lại mật khẩu', ['error' => $e->getMessage()]);
        }

        // Có tài khoản hay không, gửi quá nhanh hay lỗi thư đều báo y hệt, để không ai dò được email nào đã đăng ký.
        // Chống spam đã có throttle trên route (5 lần/phút) + mỗi email 1 thư/phút (config/auth.php)
        return back()->with('success', 'Nếu email này có tài khoản ZomZop, thư hướng dẫn đặt lại mật khẩu đã được gửi. Bạn kiểm tra hộp thư (cả mục Spam) nhé.');
    }

    public function showReset(Request $request, string $token)
    {
        return view('auth.reset-password', ['token' => $token, 'email' => (string) $request->query('email')]);
    }

    public function reset(Request $request)
    {
        $request->validate([
            'token'    => 'required',
            'email'    => 'required|email',
            'password' => 'required|min:6|confirmed',
        ], [
            'password.required'  => 'Vui lòng nhập mật khẩu mới.',
            'password.min'       => 'Mật khẩu phải ít nhất 6 ký tự.',
            'password.confirmed' => 'Xác nhận mật khẩu không khớp.',
        ]);

        $status = Password::reset($request->only('email', 'password', 'password_confirmation', 'token'), function ($user, string $password) {
            $user->forceFill([
                'password'       => Hash::make($password),
                'remember_token' => Str::random(60), // đăng xuất "ghi nhớ đăng nhập" ở các máy khác
            ]);
            // Bấm được link trong thư = chủ email → coi như đã xác thực. Tài khoản chưa xác thực có thể do người khác
            // tạo/gắn Google-Facebook của họ trước → gỡ liên kết mạng xã hội (giống SocialAuthController)
            if (!$user->hasVerifiedEmail()) {
                $user->forceFill(['email_verified_at' => now(), 'google_id' => null, 'facebook_id' => null]);
            }
            $user->save();
            // Đăng xuất mọi phiên đang mở của tài khoản (kẻ đang giữ phiên không dùng tiếp được)
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }
            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'Link đặt lại mật khẩu không hợp lệ hoặc đã hết hạn. Vui lòng yêu cầu lại.']);
        }

        return redirect()->route('login')->with('success', 'Đã đặt lại mật khẩu. Bạn đăng nhập bằng mật khẩu mới nhé.');
    }
}
