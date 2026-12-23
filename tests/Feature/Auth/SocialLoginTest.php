<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Mail\SocialEmailVerifyMail;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialUser;
use Mockery;
use Tests\Feature\Manager\CreatesBranchData;
use Tests\TestCase;

class SocialLoginTest extends TestCase
{
    use RefreshDatabase, CreatesBranchData;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.client_id' => 'test-id', 'services.google.client_secret' => 'x', 'services.facebook.client_id' => null]);
    }

    /** Giả lập Google trả về người dùng này ở bước callback */
    private function googleReturns(?string $email, string $id = 'g-1', string $name = 'Khách Google'): void
    {
        $this->providerReturns('google', $email, $id, $name);
    }

    private function providerReturns(string $provider, ?string $email, string $id, string $name): void
    {
        $social = (new SocialUser)->map(['id' => $id, 'name' => $name, 'email' => $email]);
        $driver = Mockery::mock();
        $driver->shouldReceive('redirectUrl')->andReturnSelf();
        $driver->shouldReceive('user')->andReturn($social);
        Socialite::shouldReceive('driver')->with($provider)->andReturn($driver);
    }

    public function test_new_google_user_becomes_customer_and_is_logged_in(): void
    {
        $this->googleReturns('moi@gmail.com');

        $this->get('/auth/google/callback')->assertRedirect(route('home'));

        $user = User::where('email', 'moi@gmail.com')->first();
        $this->assertSame('customer', $user->role);
        $this->assertSame('g-1', $user->google_id);
        $this->assertNotNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user);
    }

    public function test_second_login_finds_same_user_by_google_id(): void
    {
        $this->googleReturns('moi@gmail.com');
        $this->get('/auth/google/callback');
        auth()->logout();

        // Đổi email bên Google vẫn là người cũ
        $this->googleReturns('doi@gmail.com');
        $this->get('/auth/google/callback')->assertRedirect(route('home'));

        $this->assertAuthenticatedAs(User::where('google_id', 'g-1')->first());
        $this->assertSame(1, User::where('google_id', 'g-1')->count());
        $this->assertDatabaseMissing('users', ['email' => 'doi@gmail.com']);
    }

    /** Khách xoá tài khoản rồi đăng nhập Google lại → tài khoản mới, không lỗi trùng email */
    public function test_deleted_account_can_sign_up_again(): void
    {
        $this->googleReturns('moi@gmail.com');
        $this->get('/auth/google/callback');
        $old = auth()->user();
        $this->delete(route('account.destroy'));

        $this->get('/auth/google/callback')->assertRedirect(route('home'));

        $new = User::where('email', 'moi@gmail.com')->first();
        $this->assertFalse($new->is($old));
        $this->assertSame('g-1', $new->google_id);
        $this->assertSoftDeleted('users', ['id' => $old->id, 'google_id' => null]);
    }

    public function test_existing_customer_with_same_email_is_linked(): void
    {
        $customer = $this->makeUser('customer');
        $this->googleReturns($customer->email);

        $this->get('/auth/google/callback');

        $this->assertSame('g-1', $customer->fresh()->google_id);
        $this->assertAuthenticatedAs($customer);
    }

    public function test_staff_email_can_log_in_with_google(): void
    {
        // Nhân viên/quản lý được đăng nhập Google bằng đúng email tài khoản, vào thẳng khu làm việc
        $manager = $this->makeUser('manager', $this->makeBranch());
        $this->googleReturns($manager->email);

        $this->get('/auth/google/callback')->assertRedirect(route('manager.dashboard'));

        $this->assertAuthenticatedAs($manager);
        $this->assertSame('g-1', $manager->fresh()->google_id);
    }

    public function test_locked_customer_is_rejected(): void
    {
        $customer = $this->makeUser('customer');
        $customer->update(['is_active' => false]);
        $this->googleReturns($customer->email);

        $this->get('/auth/google/callback')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    /** Tài khoản không có email (Facebook đăng ký bằng số điện thoại): hỏi email, gửi thư xác nhận, bấm link mới tạo */
    public function test_account_without_email_must_confirm_email_by_link(): void
    {
        Mail::fake();
        config(['services.facebook.client_id' => 'fb-id', 'services.facebook.client_secret' => 'x']);
        $this->providerReturns('facebook', null, 'fb-9', 'Khách Facebook');

        $this->get('/auth/facebook/callback')->assertRedirect(route('social.email'));
        $this->get(route('social.email'))->assertOk()->assertSee('Khách Facebook');
        $this->post(route('social.email'), ['email' => 'Fb@Gmail.com'])->assertSessionHas('success');

        // Chưa bấm link: chưa có tài khoản, chưa đăng nhập
        $this->assertGuest();
        $this->assertSame(0, User::where('email', 'fb@gmail.com')->count());

        $url = null;
        Mail::assertSent(SocialEmailVerifyMail::class, function ($mail) use (&$url) {
            $url = $mail->url;
            return $mail->hasTo('fb@gmail.com');
        });

        $this->get($url)->assertRedirect(route('home'));

        $user = User::where('facebook_id', 'fb-9')->first();
        $this->assertSame('fb@gmail.com', $user->email);
        $this->assertSame('customer', $user->role);
        $this->assertNotNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user);
    }

    /** Sửa email trong link (đổi chữ ký) thì bị chặn */
    public function test_tampered_verify_link_is_rejected(): void
    {
        Mail::fake();
        config(['services.facebook.client_id' => 'fb-id', 'services.facebook.client_secret' => 'x']);
        $this->providerReturns('facebook', null, 'fb-9', 'Khách Facebook');
        $this->get('/auth/facebook/callback');
        $this->post(route('social.email'), ['email' => 'toi@gmail.com']);

        $url = null;
        Mail::assertSent(SocialEmailVerifyMail::class, function ($mail) use (&$url) { $url = $mail->url; return true; });

        $this->get(str_replace('toi%40gmail.com', 'nannhan%40gmail.com', $url))->assertForbidden();
        $this->assertSame(0, User::count());
    }

    /** Tài khoản chưa xác thực email bị người khác gắn Facebook trước: chủ email đăng nhập Google thì gỡ Facebook đó */
    public function test_verified_provider_email_removes_foreign_link_on_unverified_account(): void
    {
        $user = User::factory()->create(['email' => 'chu@gmail.com', 'role' => 'customer', 'is_active' => true, 'email_verified_at' => null]);
        $user->forceFill(['facebook_id' => 'ke-xau'])->save();
        $this->googleReturns('chu@gmail.com');

        $this->get('/auth/google/callback')->assertRedirect(route('home'));

        $user->refresh();
        $this->assertFalse(\Illuminate\Support\Facades\Hash::check('password', $user->password)); // mật khẩu cũ (có thể của người khác) mất tác dụng
        $this->assertNull($user->facebook_id);
        $this->assertSame('g-1', $user->google_id);
        $this->assertNotNull($user->email_verified_at);
    }

    /** Không cho dùng email người khác để chiếm tài khoản có sẵn */
    public function test_email_form_rejects_existing_email(): void
    {
        Mail::fake();
        config(['services.facebook.client_id' => 'fb-id', 'services.facebook.client_secret' => 'x']);
        $customer = $this->makeUser('customer');
        $this->providerReturns('facebook', null, 'fb-9', 'Khách Facebook');
        $this->get('/auth/facebook/callback');

        $this->post(route('social.email'), ['email' => $customer->email])->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertNull($customer->fresh()->facebook_id);
    }

    public function test_email_form_without_pending_login_goes_back_to_login(): void
    {
        $this->get(route('social.email'))->assertRedirect(route('login'));
        $this->post(route('social.email'), ['email' => 'a@b.com'])->assertRedirect(route('login'));
        $this->assertSame(0, User::where('email', 'a@b.com')->count());
    }

    public function test_cancel_on_provider_page_shows_message(): void
    {
        $this->get('/auth/google/callback?error=access_denied')
            ->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_expired_state_shows_message(): void
    {
        $driver = Mockery::mock();
        $driver->shouldReceive('redirectUrl')->andReturnSelf();
        $driver->shouldReceive('user')->andThrow(new \Laravel\Socialite\Two\InvalidStateException);
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);

        $this->get('/auth/google/callback')->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    /** URL trả về gửi cho Google lấy theo địa chỉ đang mở web */
    public function test_redirect_uses_callback_of_current_host(): void
    {
        $this->get('http://localhost:8000/auth/google')->assertRedirect();
        $target = $this->get('http://localhost:8000/auth/google')->headers->get('Location');

        $this->assertStringStartsWith('https://accounts.google.com/', $target);
        $this->assertStringContainsString('redirect_uri=' . urlencode('http://localhost:8000/auth/google/callback'), $target);
    }

    public function test_127_0_0_1_is_moved_to_localhost_first(): void
    {
        $this->get('http://127.0.0.1:8000/auth/google')->assertRedirect('http://localhost:8000/auth/google');
    }

    /** Chạy qua tunnel (APP_URL https): URL trả về là link https, không bị đẩy sang localhost */
    public function test_behind_tunnel_callback_uses_public_https_url(): void
    {
        \Illuminate\Support\Facades\URL::forceRootUrl('https://abc.trycloudflare.com');
        \Illuminate\Support\Facades\URL::forceScheme('https');

        $target = $this->get('http://127.0.0.1:8000/auth/google')->headers->get('Location');

        $this->assertStringStartsWith('https://accounts.google.com/', $target);
        $this->assertStringContainsString('redirect_uri=' . urlencode('https://abc.trycloudflare.com/auth/google/callback'), $target);
    }

    public function test_data_deletion_page_is_public(): void
    {
        $this->get('/xoa-du-lieu')->assertOk()->assertSee('Hướng dẫn xoá dữ liệu');
    }

    public function test_dot_test_domain_is_explained(): void
    {
        $this->get('http://zomzop.test/auth/google')->assertRedirect(route('login'))->assertSessionHasErrors('email');
    }

    public function test_buttons_always_shown_and_unconfigured_provider_says_so(): void
    {
        $this->get('/login')->assertSee('Đăng nhập bằng Google')->assertSee('Đăng nhập bằng Facebook');
        $this->get('/register')->assertSee('Đăng ký bằng Google')->assertSee('Đăng ký bằng Facebook');
        $this->get('/auth/facebook')->assertRedirect(route('login'))->assertSessionHasErrors('email');
    }
}
