<?php

namespace App\Http\Controllers\Auth;

use App\Mail\SocialEmailVerifyMail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Throwable;

/**
 * Khách đăng nhập / đăng ký bằng Google hoặc Facebook ({provider} = google | facebook).
 * Chỉ dành cho khách hàng: email trùng tài khoản nội bộ thì từ chối, tránh ai chiếm Gmail của manager là vào được trang quản lý.
 *
 * URL trả về (callback) được tạo theo đúng địa chỉ khách đang mở web (localhost:8000, link tunnel...),
 * nhờ vậy cookie phiên ở bước đi và bước về là một, Socialite không báo lỗi "state".
 * Địa chỉ đó phải được khai báo y hệt trong Google Cloud Console / Meta for Developers.
 */
class SocialAuthController extends AuthController
{
    private const PENDING = 'social_pending';

    public function redirect(Request $request, string $provider)
    {
        $name = ucfirst($provider);

        if (!config("services.{$provider}.client_id") || !config("services.{$provider}.client_secret")) {
            return redirect()->route('login')->withErrors(['email' => "Đăng nhập bằng {$name} chưa được cấu hình (thiếu khoá trong tệp .env)."]);
        }

        // Xét theo URL trả về thật (khi chạy qua tunnel, URL này là link https dù request đến từ 127.0.0.1)
        $host = parse_url($this->callbackUrl($provider), PHP_URL_HOST);

        // Google chỉ nhận "localhost", không nhận "127.0.0.1": chuyển sang localhost trước khi đi,
        // để bước về rơi đúng vào cùng một tên máy (cùng cookie phiên)
        if ($host === '127.0.0.1' && $request->getHost() === '127.0.0.1') {
            return redirect()->to(str_replace('://127.0.0.1', '://localhost', $request->fullUrl()));
        }

        // Tên miền nội bộ kiểu zomzop.test: Google/Facebook không chấp nhận làm URL trả về
        if (Str::endsWith($host, ['.test', '.local', '.localhost'])) {
            return redirect()->route('login')->withErrors(['email' => "{$name} không chấp nhận địa chỉ {$host}. Hãy mở web bằng http://localhost:8000 hoặc link chia sẻ https rồi đăng nhập lại."]);
        }

        $driver = $this->driver($provider);
        if ($provider === 'facebook') {
            $driver->scopes(['email']);
        } else {
            $driver->with(['prompt' => 'select_account']); // cho chọn tài khoản Google khác
        }

        return $driver->redirect();
    }

    public function callback(Request $request, string $provider)
    {
        abort_unless(config("services.{$provider}.client_id"), 404);
        $name = ucfirst($provider);

        // Khách bấm "Huỷ" / "Không cho phép" trên trang của Google, Facebook
        if ($request->filled('error') || $request->filled('error_code')) {
            return redirect()->route('login')->withErrors(['email' => "Bạn đã huỷ đăng nhập bằng {$name}."]);
        }

        try {
            $social = $this->driver($provider)->user();
        } catch (InvalidStateException) {
            // Cookie phiên ở bước về khác bước đi (đổi tên máy giữa chừng, phiên hết hạn, bấm Back...)
            return redirect()->route('login')->withErrors(['email' => "Phiên đăng nhập {$name} đã hết hạn, vui lòng bấm lại nút {$name}."]);
        } catch (Throwable $e) {
            // Sai client secret, URL trả về chưa khai báo, mất mạng... ghi log để còn biết đường sửa
            Log::warning("Đăng nhập {$name} thất bại", ['error' => $e->getMessage(), 'redirect' => $this->callbackUrl($provider)]);
            return redirect()->route('login')->withErrors(['email' => "Không đăng nhập được bằng {$name}, vui lòng thử lại."]);
        }

        $column = "{$provider}_id";
        $email  = $social->getEmail() ? Str::lower($social->getEmail()) : null;

        $user = User::where($column, $social->getId())->first()
            ?? ($email ? User::where('email', $email)->first() : null);

        if (!$user && !$email) {
            // Tài khoản Facebook đăng ký bằng số điện thoại không có email: hỏi khách email rồi mới tạo tài khoản
            $request->session()->put(self::PENDING, [
                'provider' => $provider,
                'id'       => (string) $social->getId(),
                'name'     => $social->getName(),
            ]);
            return redirect()->route('social.email');
        }

        if ($error = $this->rejectReason($user)) {
            return redirect()->route('login')->withErrors(['email' => $error]);
        }

        if (!$user) {
            $user = $this->createCustomer($social->getName(), $email, $column, (string) $social->getId(), verified: true);
        } elseif ($user->{$column} !== (string) $social->getId()) {
            // Lần đầu dùng mạng xã hội với tài khoản email có sẵn → nối vào.
            // Tài khoản chưa xác thực email thì gỡ liên kết mạng xã hội khác (có thể do người khác gắn vào trước)
            // và đánh dấu đã xác thực, vì Google/Facebook vừa xác nhận chủ email.
            $fill = [$column => $social->getId()];
            if (!$user->email_verified_at && $user->role === 'customer') {
                // Tài khoản chưa xác thực có thể do người khác đăng ký trước bằng email này:
                // đổi mật khẩu ngẫu nhiên, gỡ "ghi nhớ đăng nhập" và đăng xuất mọi phiên của tài khoản đó
                $fill += [
                    'google_id'         => null,
                    'facebook_id'       => null,
                    'email_verified_at' => now(),
                    'password'          => Str::random(40),
                    'remember_token'    => Str::random(60),
                ];
                if (config('session.driver') === 'database') {
                    DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
                }
            }
            $user->forceFill($fill)->save();
        }
        // Đã liên kết từ trước (đăng nhập lần 2 trở đi) → đăng nhập luôn

        return $this->loginAndRedirect($request, $user);
    }

    /** Trang hỏi email cho tài khoản mạng xã hội không cung cấp email */
    public function showEmailForm(Request $request)
    {
        $pending = $request->session()->get(self::PENDING);
        if (!$pending) {
            return redirect()->route('login');
        }

        return view('auth.social-email', ['pending' => $pending, 'providerName' => ucfirst($pending['provider'])]);
    }

    public function storeEmail(Request $request)
    {
        $pending = $request->session()->get(self::PENDING);
        if (!$pending) {
            return redirect()->route('login');
        }

        $data = $request->validate([
            'email' => 'required|email|max:255|unique:users,email',
        ], [
            'email.required' => 'Vui lòng nhập email.',
            'email.email'    => 'Email không hợp lệ.',
            'email.unique'   => 'Email này đã có tài khoản. Hãy đăng nhập bằng mật khẩu, sau đó dùng ' . ucfirst($pending['provider']) . ' ở các lần sau.',
        ]);

        // Chưa tạo tài khoản: email do khách tự gõ, phải chứng minh là chủ email trước (bấm link trong thư).
        // Nếu tạo ngay, kẻ xấu có thể gõ email của người khác rồi chiếm tài khoản đó về sau.
        $email = Str::lower($data['email']);
        // Ký trên đường dẫn tương đối: qua tunnel, web nhận request với tên máy nội bộ khác link https
        $url = \App\Providers\AppServiceProvider::mailUrl(URL::temporarySignedRoute('social.verify', now()->addMinutes(60), [
            'provider' => $pending['provider'],
            'id'       => $pending['id'],
            'name'     => $pending['name'],
            'email'    => $email,
        ], absolute: false));
        Mail::to($email)->send(new SocialEmailVerifyMail($url, ucfirst($pending['provider']), $pending['name']));

        return back()->with('success', "Đã gửi thư xác nhận tới {$email}. Hãy mở thư và bấm \"Xác nhận email\" để hoàn tất đăng ký (link có hiệu lực 60 phút).");
    }

    /** Khách bấm link trong thư: lúc này mới tạo tài khoản và đăng nhập */
    public function verifyEmail(Request $request)
    {
        $data = $request->validate([
            'provider' => 'required|in:google,facebook',
            'id'       => 'required|string',
            'name'     => 'nullable|string|max:255',
            'email'    => 'required|email',
        ]);
        $column = "{$data['provider']}_id";

        $user = User::where($column, $data['id'])->first();
        if (!$user) {
            if (User::where('email', $data['email'])->exists()) {
                return redirect()->route('login')->withErrors(['email' => 'Email này đã có tài khoản. Hãy đăng nhập bằng mật khẩu.']);
            }
            $user = $this->createCustomer($data['name'] ?? null, $data['email'], $column, $data['id'], verified: true);
        }

        if ($error = $this->rejectReason($user)) {
            return redirect()->route('login')->withErrors(['email' => $error]);
        }

        $request->session()->forget(self::PENDING);

        return $this->loginAndRedirect($request, $user);
    }

    /** Socialite driver có URL trả về theo địa chỉ khách đang mở web */
    private function driver(string $provider)
    {
        return Socialite::driver($provider)->redirectUrl($this->callbackUrl($provider));
    }

    private function callbackUrl(string $provider): string
    {
        // Cho phép ép cố định trong .env (GOOGLE_REDIRECT_URI / FACEBOOK_REDIRECT_URI) nếu cần
        return config("services.{$provider}.redirect") ?: route('social.callback', $provider);
    }

    private function rejectReason(?User $user): ?string
    {
        // Mọi vai trò (khách, nhân viên, quản lý, admin) đều được đăng nhập bằng Google/Facebook
        // khi email đã được Google/Facebook xác nhận; đăng nhập xong sẽ vào đúng trang theo vai trò
        if ($user && !$user->is_active) {
            return 'Tài khoản của bạn đã bị khóa. Vui lòng liên hệ hỗ trợ.';
        }
        return null;
    }

    private function createCustomer(?string $name, string $email, string $column, string $socialId, bool $verified): User
    {
        $user = User::create([
            'name'      => $name ?: Str::before($email, '@'),
            'email'     => $email,
            'password'  => Str::random(40), // khách không biết mật khẩu này; chỉ đăng nhập bằng mạng xã hội
            'role'      => 'customer',
            'is_active' => true,
        ]);
        // Email do Google/Facebook xác nhận thì coi như đã xác thực; email khách tự gõ thì chưa
        $user->forceFill([$column => $socialId, 'email_verified_at' => $verified ? now() : null])->save();

        return $user;
    }

    private function loginAndRedirect(Request $request, User $user)
    {
        Auth::login($user, true);
        $request->session()->regenerate();

        return $this->redirectByRole($user);
    }
}
