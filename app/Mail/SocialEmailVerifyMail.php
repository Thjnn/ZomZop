<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Thư xác nhận email cho khách đăng ký bằng Facebook/Google mà tài khoản mạng xã hội không có email */
class SocialEmailVerifyMail extends Mailable
{
    use Queueable;

    public function __construct(public string $url, public string $providerName, public ?string $name)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Xác nhận email để hoàn tất đăng ký ZomZop');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.social-verify');
    }
}
