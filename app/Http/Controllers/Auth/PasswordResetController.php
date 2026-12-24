<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\PasswordOtpMail;
use App\Models\User;
use App\Support\EmailOtp;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/** Quên mật khẩu: gửi mã OTP 6 số qua email, nhập đúng mã thì đặt được mật khẩu mới */
class PasswordResetController extends Controller
{
    public function showRequest()
    {
        return view('auth.forgot-password');
    }

    public function sendCode(Request $request)
    {
        $data = $request->validate(['email' => 'required|email|max:150'], [
            'email.required' => 'Vui lòng nhập email.',
            'email.email'    => 'Email không đúng định dạng.',
        ]);

        // Mỗi email tối đa 1 thư/phút, để không ai dùng web làm ngập hộp thư người khác. Đếm theo email lưu trong DB:
        // MySQL so sánh bỏ dấu ("án@" khớp "an@") nên đếm theo chữ khách gõ thì đổi dấu là lách được
        $user = User::where('email', $data['email'])->first();
        RateLimiter::attempt('password-otp-mail:' . sha1(strtolower($user->email ?? $data['email'])), 1, function () use ($user) {
            if (!$user) {
                return;
            }
            try {
                Mail::to($user->email)->send(new PasswordOtpMail($user, EmailOtp::issue($user->email, EmailOtp::RESET)));
            } catch (Throwable $e) {
                Log::warning('Không gửi được thư đặt lại mật khẩu', ['error' => $e->getMessage()]);
            }
        }, 60);

        // Có tài khoản hay không, gửi quá nhanh hay lỗi thư đều báo y hệt, để không ai dò được email nào đã đăng ký
        $request->session()->put('password_reset_email', $data['email']);

        return redirect()->route('password.reset')->with('success', 'Nếu email này có tài khoản ZomZop, mã 6 số đã được gửi. Bạn kiểm tra hộp thư (cả mục Spam) nhé. Mỗi phút chỉ gửi được một mã.');
    }

    public function showReset(Request $request)
    {
        $email = $request->session()->get('password_reset_email');

        return $email ? view('auth.reset-password', compact('email')) : redirect()->route('password.request');
    }

    public function reset(Request $request)
    {
        $request->merge(['code' => EmailOtp::clean($request->code)]);
        // Kiểm tra mật khẩu mới trước, để gõ sai mật khẩu không làm mất mã
        $data = $request->validate([
            'email'    => 'required|email|max:150',
            'code'     => 'required|digits:6',
            'password' => 'required|min:6|confirmed',
        ], [
            'code.required'      => 'Vui lòng nhập mã xác thực.',
            'code.digits'        => 'Mã xác thực gồm 6 chữ số.',
            'password.required'  => 'Vui lòng nhập mật khẩu mới.',
            'password.min'       => 'Mật khẩu phải ít nhất 6 ký tự.',
            'password.confirmed' => 'Xác nhận mật khẩu không khớp.',
        ]);

        $error = EmailOtp::check($data['email'], EmailOtp::RESET, $data['code']);
        $user  = $error ? null : User::where('email', $data['email'])->first();
        if (!$user) {
            return back()->withInput($request->only('email'))->withErrors(['code' => $error ?? 'Tài khoản không còn tồn tại.']);
        }

        $user->forceFill([
            'password'       => Hash::make($data['password']),
            'remember_token' => Str::random(60), // đăng xuất "ghi nhớ đăng nhập" ở các máy khác
        ]);
        // Nhập đúng mã trong thư = chủ email → coi như đã xác thực. Tài khoản chưa xác thực có thể do người khác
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
        $request->session()->forget('password_reset_email');

        return redirect()->route('login')->with('success', 'Đã đặt lại mật khẩu. Bạn đăng nhập bằng mật khẩu mới nhé.');
    }
}
