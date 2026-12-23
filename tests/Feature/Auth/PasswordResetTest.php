<?php

namespace Tests\Feature\Auth;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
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
    }

    public function test_login_page_links_to_forgot_password(): void
    {
        $this->get('/login')->assertSee(route('password.request'));
        $this->get('/quen-mat-khau')->assertOk()->assertSee('Quên mật khẩu');
    }

    public function test_link_is_sent_and_mail_points_to_app_url(): void
    {
        config(['app.url' => 'https://zomzop.example']);
        $user = $this->makeUser('customer');

        $this->post('/quen-mat-khau', ['email' => $user->email])->assertSessionHas('success');

        Notification::assertSentTo($user, ResetPassword::class, function ($n) use ($user) {
            $mail = $n->toMail($user);
            $this->assertSame('Đặt lại mật khẩu ZomZop', $mail->subject);
            $this->assertStringStartsWith('https://zomzop.example/dat-lai-mat-khau/', $mail->viewData['url']);

            return true;
        });
    }

    public function test_unknown_email_gets_same_message(): void
    {
        $this->post('/quen-mat-khau', ['email' => 'khong-co@gmail.com'])->assertSessionHas('success')->assertSessionHasNoErrors();
        Notification::assertNothingSent();
    }

    public function test_reset_with_valid_token_changes_password_and_verifies_email(): void
    {
        $user = $this->makeUser('customer');
        $user->forceFill(['email_verified_at' => null])->save();
        $this->post('/quen-mat-khau', ['email' => $user->email]);

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $this->get("/dat-lai-mat-khau/{$token}?email={$user->email}")->assertOk()->assertSee($user->email);
        $this->post('/dat-lai-mat-khau', [
            'token' => $token, 'email' => $user->email, 'password' => 'matkhaumoi', 'password_confirmation' => 'matkhaumoi',
        ])->assertRedirect(route('login'));

        $user->refresh();
        $this->assertTrue(Hash::check('matkhaumoi', $user->password));
        $this->assertTrue($user->hasVerifiedEmail());

        // Dùng lại link lần 2 không được
        $this->post('/dat-lai-mat-khau', [
            'token' => $token, 'email' => $user->email, 'password' => 'khac12345', 'password_confirmation' => 'khac12345',
        ])->assertSessionHasErrors('email');
    }

    public function test_wrong_token_is_rejected(): void
    {
        $user = $this->makeUser('customer');

        $this->post('/dat-lai-mat-khau', [
            'token' => 'sai', 'email' => $user->email, 'password' => 'matkhaumoi', 'password_confirmation' => 'matkhaumoi',
        ])->assertSessionHasErrors('email');
        $this->assertFalse(Hash::check('matkhaumoi', $user->fresh()->password));
    }

    public function test_reset_of_unverified_account_unlinks_social_and_kills_sessions(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->makeUser('customer');
        $user->forceFill(['email_verified_at' => null, 'google_id' => 'g-attacker', 'facebook_id' => 'f-attacker'])->save();
        \DB::table('sessions')->insert(['id' => 'phien-cu', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $token = \Illuminate\Support\Facades\Password::createToken($user);
        $this->post('/dat-lai-mat-khau', [
            'token' => $token, 'email' => $user->email, 'password' => 'matkhaumoi', 'password_confirmation' => 'matkhaumoi',
        ])->assertRedirect(route('login'));

        $user->refresh();
        $this->assertNull($user->google_id);
        $this->assertNull($user->facebook_id);
        $this->assertDatabaseMissing('sessions', ['id' => 'phien-cu']);
    }

    public function test_throttled_request_looks_the_same_as_normal(): void
    {
        $user = $this->makeUser('customer');
        $this->post('/quen-mat-khau', ['email' => $user->email])->assertSessionHas('success');
        $this->post('/quen-mat-khau', ['email' => $user->email])->assertSessionHas('success')->assertSessionHasNoErrors();
    }

    public function test_changing_email_in_profile_unlinks_social(): void
    {
        $user = $this->makeUser('customer');
        $user->forceFill(['google_id' => 'g-1'])->save();

        $this->actingAs($user)->put('/profile', ['name' => $user->name, 'email' => 'moi@gmail.com']);

        $this->assertNull($user->fresh()->google_id);
    }
}
