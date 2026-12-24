<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function register(string $email = 'moi@gmail.com')
    {
        return $this->post('/register', [
            'name' => 'Khách Mới', 'email' => $email, 'phone' => '0901234567',
            'password' => 'matkhau123', 'password_confirmation' => 'matkhau123',
        ]);
    }

    /** Lấy link trong thư xác thực đã gửi cho $user */
    private function verifyUrl(User $user): string
    {
        $url = null;
        Notification::assertSentTo($user, VerifyEmail::class, function ($n) use ($user, &$url) {
            $url = $n->toMail($user)->viewData['url'];
            return true;
        });

        return $url;
    }

    public function test_register_sends_mail_and_account_is_unverified(): void
    {
        Notification::fake();

        $this->register()->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'moi@gmail.com')->first();
        $this->assertNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user);
        Notification::assertSentTo($user, VerifyEmail::class);
        $this->get(route('verification.notice'))->assertOk()->assertSee('moi@gmail.com');
    }

    /** Mã trong thư mới nhất (mỗi lần dựng thư là một mã mới, giống lúc gửi thật) */
    private function newCode(User $user): string
    {
        return (new VerifyEmail)->toMail($user)->viewData['code'];
    }

    private function wrong(string $code): string
    {
        return $code === '111111' ? '222222' : '111111';
    }

    public function test_real_mail_contains_code_that_verifies_account(): void
    {
        $this->register(); // không fake: thư đi qua mailer "array"
        $user = User::where('email', 'moi@gmail.com')->first();
        $html = app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage()->getHtmlBody();
        $this->assertSame(1, preg_match('/>(\d{6})</', $html, $m));

        $this->post(route('verification.code'), ['code' => substr($m[1], 0, 3) . ' ' . substr($m[1], 3)])
            ->assertRedirect(route('home'))->assertSessionHasNoErrors();
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_wrong_expired_and_replaced_codes_are_rejected(): void
    {
        $user = User::factory()->unverified()->create(['role' => 'customer', 'is_active' => true]);
        $this->actingAs($user);
        $old = $this->newCode($user);

        $this->post(route('verification.code'), ['code' => 'abc'])->assertSessionHasErrors('code');
        $this->post(route('verification.code'), ['code' => $this->wrong($old)])->assertSessionHasErrors('code');

        do { $new = $this->newCode($user); } while ($new === $old);
        $this->post(route('verification.code'), ['code' => $old])->assertSessionHasErrors('code');

        $this->travel(11)->minutes();
        $this->post(route('verification.code'), ['code' => $new])->assertSessionHasErrors('code');
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_code_stops_working_after_changing_email(): void
    {
        $user = User::factory()->unverified()->create(['role' => 'customer', 'is_active' => true]);
        $code = $this->newCode($user);
        $user->update(['email' => 'nguoi-khac@gmail.com']);

        $this->actingAs($user)->post(route('verification.code'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertNull($user->fresh()->email_verified_at);
    }

    /** Đổi email chen giữa lúc kiểm mã và lúc lưu: email mới không được xác thực ké */
    public function test_email_changed_during_verification_is_not_verified(): void
    {
        $user = User::factory()->unverified()->create(['role' => 'customer', 'is_active' => true]);
        $code = $this->newCode($user);
        $this->actingAs($user); // giữ bản cũ của tài khoản như request đang chạy dở
        User::whereKey($user->id)->update(['email' => 'nan-nhan@gmail.com']);

        $this->post(route('verification.code'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertNull(User::find($user->id)->email_verified_at);
    }

    /** Sai 5 lần thì khoá 10 phút, xin mã mới cũng không mở khoá sớm */
    public function test_too_many_wrong_codes_locks_even_after_resend(): void
    {
        $user = User::factory()->unverified()->create(['role' => 'customer', 'is_active' => true]);
        $this->actingAs($user);
        $code = $this->newCode($user);
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('verification.code'), ['code' => $this->wrong($code)]);
        }

        $this->post(route('verification.code'), ['code' => $this->newCode($user)])->assertSessionHasErrors('code');
        $this->assertNull($user->fresh()->email_verified_at);

        $this->travel(11)->minutes();
        $this->post(route('verification.code'), ['code' => $this->newCode($user)])->assertSessionHasNoErrors();
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_unverified_customer_cannot_checkout(): void
    {
        Notification::fake();
        $this->register();

        $this->get('/checkout')->assertRedirect(route('verification.notice'));
        $this->post('/checkout/store')->assertRedirect(route('verification.notice'));
    }

    public function test_link_in_mail_verifies_account(): void
    {
        Notification::fake();
        $this->register();
        $user = User::where('email', 'moi@gmail.com')->first();

        $this->get($this->verifyUrl($user))->assertRedirect(route('home'));

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    /** Header Host giả không lọt vào link trong thư: link luôn theo APP_URL */
    public function test_mail_link_ignores_spoofed_host(): void
    {
        Notification::fake();
        $this->post('http://evil.example/register', [
            'name' => 'Khách Mới', 'email' => 'moi@gmail.com', 'phone' => '0901234567',
            'password' => 'matkhau123', 'password_confirmation' => 'matkhau123',
        ]);
        $user = User::where('email', 'moi@gmail.com')->first();

        $url = $this->verifyUrl($user);
        $this->assertStringStartsWith(rtrim(config('app.url'), '/') . '/', $url);
        $this->assertStringNotContainsString('evil.example', $url);
    }

    /** Mở link trên máy khác (chưa đăng nhập) vẫn xác thực được */
    public function test_link_works_without_login(): void
    {
        Notification::fake();
        $this->register();
        $user = User::where('email', 'moi@gmail.com')->first();
        $url = $this->verifyUrl($user);
        auth()->logout();

        $this->get($url)->assertRedirect(route('login'));
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_tampered_or_expired_link_is_rejected(): void
    {
        Notification::fake();
        $this->register();
        $user = User::where('email', 'moi@gmail.com')->first();
        $url = $this->verifyUrl($user);

        $this->get(str_replace("/{$user->id}/", '/999/', $url))->assertForbidden();
        $this->travel(61)->minutes();
        $this->get($url)->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_resend_mail(): void
    {
        Notification::fake();
        $this->register();
        $user = User::where('email', 'moi@gmail.com')->first();

        $this->post(route('verification.send'))->assertSessionHas('success');
        Notification::assertSentToTimes($user, VerifyEmail::class, 2);
    }

    public function test_changing_email_requires_verifying_again(): void
    {
        Notification::fake();
        $user = User::factory()->create(['role' => 'customer', 'is_active' => true]);

        $this->actingAs($user)->put(route('account.update'), ['name' => $user->name, 'email' => 'email-moi@gmail.com'])
            ->assertRedirect(route('verification.notice'));

        $this->assertNull($user->fresh()->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    /** Ai đó đăng ký trước bằng email người khác rồi bỏ đó: sau 24 giờ chủ thật đăng ký lại được */
    public function test_stale_unverified_account_is_released(): void
    {
        Notification::fake();
        $old = User::factory()->unverified()->create(['email' => 'chu@gmail.com', 'role' => 'customer', 'created_at' => now()->subDays(2)]);

        $this->register('chu@gmail.com')->assertRedirect(route('verification.notice'));

        $this->assertSoftDeleted('users', ['id' => $old->id]);
        $this->assertSame(1, User::where('email', 'chu@gmail.com')->count());
    }

    public function test_recent_unverified_account_still_blocks_email(): void
    {
        Notification::fake();
        User::factory()->unverified()->create(['email' => 'chu@gmail.com', 'role' => 'customer']);

        $this->register('chu@gmail.com')->assertSessionHasErrors('email');
    }

    public function test_verified_account_is_never_released(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'chu@gmail.com', 'role' => 'customer', 'created_at' => now()->subDays(5)]);

        $this->register('chu@gmail.com')->assertSessionHasErrors('email');
    }

    public function test_register_rejects_invalid_phone_and_strips_spaces(): void
    {
        Notification::fake();

        $this->post('/register', [
            'name' => 'Khách', 'email' => 'sai@gmail.com', 'phone' => 'abc123',
            'password' => 'matkhau123', 'password_confirmation' => 'matkhau123',
        ])->assertSessionHasErrors('phone');
        $this->assertGuest();

        $this->post('/register', [
            'name' => 'Khách', 'email' => 'dung@gmail.com', 'phone' => '090 123 4567',
            'password' => 'matkhau123', 'password_confirmation' => 'matkhau123',
        ])->assertRedirect(route('verification.notice'));
        $this->assertSame('0901234567', User::where('email', 'dung@gmail.com')->value('phone'));
    }

    public function test_dev_machine_with_log_mailer_shows_verify_link(): void
    {
        Notification::fake();
        $this->withoutVite();
        $this->register();

        // Máy dev, thư chỉ ghi log → hiện link để bấm xác thực luôn
        $this->app['env'] = 'local';
        config(['mail.default' => 'log']);
        $this->get('/email/verify')->assertOk()->assertSee('Bấm vào đây để xác thực ngay');

        // Mở qua link chia sẻ (tunnel): khách bên ngoài không thấy link
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])->get('/email/verify')->assertDontSee('Bấm vào đây để xác thực ngay');
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->get('http://abc.trycloudflare.com/email/verify')->assertDontSee('Bấm vào đây để xác thực ngay');
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);

        // Host thật (production) không bao giờ lộ link
        $this->app['env'] = 'production';
        $this->get('/email/verify')->assertOk()->assertDontSee('Bấm vào đây để xác thực ngay');
    }
}
