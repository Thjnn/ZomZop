<?php

namespace Tests\Feature\Auth;

use App\Mail\PasswordOtpMail;
use App\Models\User;
use App\Support\EmailOtp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Manager\CreatesBranchData;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase, CreatesBranchData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        Mail::fake();
    }

    public function test_login_page_links_to_forgot_password(): void
    {
        $this->get('/login')->assertSee(route('password.request'));
        $this->get('/quen-mat-khau')->assertOk()->assertSee('Quên mật khẩu');
    }

    /** Xin mã rồi đọc mã trong thư vừa gửi */
    private function requestCode(User $user): string
    {
        $this->post('/quen-mat-khau', ['email' => $user->email])->assertRedirect(route('password.reset'));
        $mail = Mail::sent(PasswordOtpMail::class)->last();
        $this->assertTrue($mail->hasTo($user->email));

        return $mail->code;
    }

    private function reset(string $email, string $code, string $password = 'matkhaumoi')
    {
        return $this->post('/dat-lai-mat-khau', ['email' => $email, 'code' => $code, 'password' => $password, 'password_confirmation' => $password]);
    }

    private function wrong(string $code): string
    {
        return $code === '111111' ? '222222' : '111111';
    }

    public function test_mail_contains_code(): void
    {
        $user = $this->makeUser('customer');
        $mail = new PasswordOtpMail($user, '012345');
        $mail->assertHasSubject('Mã đặt lại mật khẩu ZomZop');
        $mail->assertSeeInHtml('012345');
    }

    public function test_code_changes_password_verifies_email_and_works_once(): void
    {
        $user = $this->makeUser('customer');
        $user->forceFill(['email_verified_at' => null])->save();
        $code = $this->requestCode($user);

        $this->get('/dat-lai-mat-khau')->assertOk()->assertSee($user->email);
        $this->reset($user->email, $code)->assertRedirect(route('login'));

        $user->refresh();
        $this->assertTrue(Hash::check('matkhaumoi', $user->password));
        $this->assertTrue($user->hasVerifiedEmail());

        $this->reset($user->email, $code, 'khac12345')->assertSessionHasErrors('code');
        $this->assertTrue(Hash::check('matkhaumoi', $user->fresh()->password));
    }

    public function test_unknown_email_looks_the_same(): void
    {
        $this->get('/dat-lai-mat-khau')->assertRedirect(route('password.request'));
        $user = $this->makeUser('customer');
        $code = $this->requestCode($user);
        $known = session('success');
        $error = ['code' => 'Mã không đúng hoặc đã hết hạn. Hãy dùng mã trong thư mới nhất, hoặc bấm "Gửi lại mã".'];
        $this->reset($user->email, $this->wrong($code))->assertSessionHasErrors($error);

        $this->post('/quen-mat-khau', ['email' => 'khong-co@gmail.com'])->assertRedirect(route('password.reset'))->assertSessionHas('success', $known);
        $this->reset('khong-co@gmail.com', '123456')->assertSessionHasErrors($error);
        Mail::assertSent(PasswordOtpMail::class, 1);
    }

    public function test_wrong_expired_and_verify_codes_are_rejected(): void
    {
        $user = $this->makeUser('customer');
        $code = $this->requestCode($user);
        $this->reset($user->email, $this->wrong($code))->assertSessionHasErrors('code');

        // Mã của thư xác thực email không dùng để đổi mật khẩu được
        do { $verify = EmailOtp::issue($user->email, EmailOtp::VERIFY); } while ($verify === $code);
        $this->reset($user->email, $verify)->assertSessionHasErrors('code');

        $this->travel(11)->minutes();
        $this->reset($user->email, $code)->assertSessionHasErrors('code');
        $this->assertFalse(Hash::check('matkhaumoi', $user->fresh()->password));
    }

    public function test_locked_after_five_wrong_codes_even_with_right_code(): void
    {
        $user = $this->makeUser('customer');
        $code = $this->requestCode($user);
        for ($i = 0; $i < 5; $i++) {
            $this->reset($user->email, $this->wrong($code));
        }

        $this->reset($user->email, $code)->assertSessionHasErrors('code');
        $this->assertFalse(Hash::check('matkhaumoi', $user->fresh()->password));
    }

    public function test_bad_new_password_does_not_consume_code(): void
    {
        $user = $this->makeUser('customer');
        $code = $this->requestCode($user);

        $this->reset($user->email, $code, '123')->assertSessionHasErrors('password');
        $this->reset($user->email, $code)->assertRedirect(route('login'));
    }

    public function test_reset_of_unverified_account_unlinks_social_and_kills_sessions(): void
    {
        $user = $this->makeUser('customer');
        $user->forceFill(['email_verified_at' => null, 'google_id' => 'g-attacker', 'facebook_id' => 'f-attacker'])->save();
        $code = $this->requestCode($user);
        config(['session.driver' => 'database']);
        \DB::table('sessions')->insert(['id' => 'phien-cu', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->reset($user->email, $code)->assertRedirect(route('login'));

        $user->refresh();
        $this->assertNull($user->google_id);
        $this->assertNull($user->facebook_id);
        $this->assertDatabaseMissing('sessions', ['id' => 'phien-cu']);
    }

    public function test_one_mail_per_minute_but_same_message(): void
    {
        $user = $this->makeUser('customer');
        $this->requestCode($user);
        $this->post('/quen-mat-khau', ['email' => $user->email])->assertSessionHas('success')->assertSessionHasNoErrors();
        Mail::assertSent(PasswordOtpMail::class, 1);

        $this->travel(61)->seconds();
        $this->requestCode($user);
        Mail::assertSent(PasswordOtpMail::class, 2);
    }

    public function test_changing_email_in_profile_unlinks_social(): void
    {
        $user = $this->makeUser('customer');
        $user->forceFill(['google_id' => 'g-1'])->save();

        $this->actingAs($user)->put('/profile', ['name' => $user->name, 'email' => 'moi@gmail.com']);

        $this->assertNull($user->fresh()->google_id);
    }
}
