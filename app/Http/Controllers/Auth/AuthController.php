<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;

class AuthController extends Controller
{
    // ── HIỂN THỊ TRANG ───────────────────────────────────────

    /** Hiển thị trang đăng nhập */
    public function showLogin()
    {
        // Nếu đã đăng nhập rồi thì redirect về trang chủ
        if (Auth::check()) {
            return redirect()->route('home');
        }
        return view('auth.login');
    }

    /** Hiển thị trang đăng ký */
    public function showRegister()
    {
        if (Auth::check()) {
            return redirect()->route('home');
        }
        return view('auth.register');
    }

    // ── XỬ LÝ LOGIC ─────────────────────────────────────────

    /** Xử lý đăng nhập */
    public function login(Request $request)
    {
        // Validate dữ liệu từ form
        $request->validate([
            'email'    => 'required|email',
            'password' => 'required|min:6',
        ], [
            'email.required'    => 'Vui lòng nhập email.',
            'email.email'       => 'Email không đúng định dạng.',
            'password.required' => 'Vui lòng nhập mật khẩu.',
            'password.min'      => 'Mật khẩu phải ít nhất 6 ký tự.',
        ]);

        // Thử đăng nhập
        $credentials = $request->only('email', 'password');
        $remember    = $request->boolean('remember'); // checkbox "Ghi nhớ đăng nhập"

        if (Auth::attempt($credentials, $remember)) {
            $user = Auth::user();

            // Kiểm tra tài khoản có bị khóa không
            if (!$user->is_active) {
                Auth::logout();
                return back()->withErrors([
                    'email' => 'Tài khoản của bạn đã bị khóa. Vui lòng liên hệ hỗ trợ.',
                ]);
            }

            // Redirect theo role
            return $this->redirectByRole($user);
        }

        // Sai email hoặc mật khẩu
        return back()->withErrors([
            'email' => 'Email hoặc mật khẩu không đúng.',
        ])->withInput($request->only('email'));
    }

    /** Xử lý đăng ký */
    public function register(Request $request)
    {
        // Bỏ khoảng trắng trong SĐT ("090 123 4567"), cùng quy tắc với hồ sơ / sổ địa chỉ
        $request->merge(['phone' => preg_replace('/\s+/', '', (string) $request->phone)]);

        $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => ['required', 'email', 'max:150', function ($attribute, $value, $fail) {
                if (User::where('email', $value)->exists() && !$this->releaseStaleUnverified($value)) {
                    $fail('Email này đã được sử dụng.');
                }
            }],
            'phone'    => ['required', 'regex:/^(0|\+84)[0-9]{9,10}$/'],
            'password' => 'required|min:6|confirmed', // confirmed = phải có password_confirmation
        ], [
            'name.required'      => 'Vui lòng nhập họ tên.',
            'email.required'     => 'Vui lòng nhập email.',
            'email.email'        => 'Email không đúng định dạng.',
            'email.unique'       => 'Email này đã được sử dụng.',
            'phone.required'     => 'Vui lòng nhập số điện thoại.',
            'phone.regex'        => 'Số điện thoại không hợp lệ (VD: 0901234567).',
            'password.required'  => 'Vui lòng nhập mật khẩu.',
            'password.min'       => 'Mật khẩu phải ít nhất 6 ký tự.',
            'password.confirmed' => 'Xác nhận mật khẩu không khớp.',
        ]);

        // Tạo user mới với role customer
        $user = User::create([
            'name'      => $request->name,
            'email'     => $request->email,
            'phone'     => $request->phone,
            'password'  => Hash::make($request->password),
            'role'      => 'customer',
            'is_active' => true,
        ]);

        // Đăng nhập luôn, nhưng phải bấm link trong thư xác thực mới đặt hàng được
        Auth::login($user);
        $request->session()->regenerate();

        $sent = EmailVerificationController::sendTo($user);

        return redirect()->route('verification.notice')->with($sent ? 'success' : 'warning', $sent
            ? 'Đăng ký thành công! Hãy mở email để xác thực tài khoản.'
            : 'Đăng ký thành công nhưng chưa gửi được thư xác thực, bạn bấm "Gửi lại thư xác thực" nhé.');
    }

    /**
     * Có người đăng ký email này trước nhưng không bao giờ xác thực (có thể là người khác gõ nhầm/cố ý):
     * quá 24 giờ, chưa có đơn hàng thì giải phóng email cho chủ thật đăng ký. Trả về true nếu đã giải phóng.
     */
    private function releaseStaleUnverified(string $email): bool
    {
        $old = User::where('email', $email)->first();
        if (!$old || $old->role !== 'customer' || $old->hasVerifiedEmail()
            || $old->created_at?->gt(now()->subDay()) || $old->orders()->exists()) {
            return false;
        }

        // Giống xoá tài khoản: đổi email để nhả ràng buộc unique, rồi xoá mềm
        $old->forceFill(['email' => "released-{$old->id}-{$old->email}", 'google_id' => null, 'facebook_id' => null])->save();
        $old->delete();

        return true;
    }

    /** Xử lý đăng xuất */
    public function logout(Request $request)
    {
        Auth::logout();

        // Xóa session để tránh lỗi bảo mật
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'Đã đăng xuất thành công!');
    }

    // ── HELPER ───────────────────────────────────────────────

    /** Redirect đúng trang theo role sau khi login */
    protected function redirectByRole(User $user)
    {
        // Lấy và xoá trang đã ghi nhớ trước khi đăng nhập; để lại trong session
        // thì lần redirect()->intended() sau (vd. chọn chi nhánh) sẽ nhảy lung tung
        $intended = session()->pull('url.intended');

        // Khách quay lại trang đang xem dở, trừ khu vực nội bộ (sẽ bị 403)
        $intendedPath    = $intended ? (parse_url($intended, PHP_URL_PATH) ?? '/') : null;
        $internal        = $intendedPath && collect(['/manager', '/admin', '/staff', '/kitchen'])->contains(fn ($p) => str_starts_with($intendedPath, $p));
        $customerTarget  = $intendedPath && !$internal ? $intended : route('home');

        if ($user->role === 'customer' || !in_array($user->role, ['admin', 'manager', 'staff', 'kitchen'], true)) {
            return redirect()->to($customerTarget);
        }

        // Nhân viên vào thẳng máy POS; trang "Của tôi" mở bằng nút trên thanh đầu trang
        if ($user->role === 'staff') {
            return redirect()->route('staff.pos');
        }

        // Các role nội bộ còn lại có trang riêng: admin.dashboard, manager.dashboard, kitchen.dashboard
        return redirect()->route("{$user->role}.dashboard");
    }
}
