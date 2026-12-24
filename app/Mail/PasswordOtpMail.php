<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Thư chứa mã OTP để đặt lại mật khẩu */
class PasswordOtpMail extends Mailable
{
    use Queueable;

    public function __construct(public User $user, public string $code)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Mã đặt lại mật khẩu ZomZop');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.reset-password');
    }
}
