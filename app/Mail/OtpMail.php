<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public $otp;

    public $expiration;

    public $purpose;

    public function __construct(string $otp, int $expiration, string $purpose = 'password_reset')
    {
        $this->otp = $otp;
        $this->expiration = $expiration;
        $this->purpose = $purpose;
    }

    public function envelope(): Envelope
    {
        $subject = 'رمز التحقق';
        if ($this->purpose === 'password_reset') {
            $subject = 'رمز استعادة كلمة المرور';
        } elseif ($this->purpose === 'change_email') {
            $subject = 'تأكيد تغيير البريد الإلكتروني';
        } elseif ($this->purpose === 'change_phone') {
            $subject = 'تأكيد تغيير رقم الهاتف';
        }

        return new Envelope(
            subject: $subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.otp',
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
