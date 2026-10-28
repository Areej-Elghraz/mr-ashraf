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

    /**
     * Purpose-specific presentation: subject, heading and explanation.
     *
     * @var array<string, array{subject: string, title: string, intro: string}>
     */
    private const PURPOSES = [
        'password_reset' => [
            'subject' => 'رمز استعادة كلمة المرور',
            'title' => 'إعادة تعيين كلمة المرور',
            'intro' => 'تلقّينا طلبًا لإعادة تعيين كلمة المرور الخاصة بحسابك. استخدم رمز التحقق التالي لإكمال العملية.',
        ],
        'change_email' => [
            'subject' => 'تأكيد تغيير البريد الإلكتروني',
            'title' => 'تأكيد البريد الإلكتروني الجديد',
            'intro' => 'تلقّينا طلبًا لتغيير البريد الإلكتروني لحسابك إلى هذا العنوان. استخدم رمز التحقق التالي لتأكيد التغيير.',
        ],
        'change_phone' => [
            'subject' => 'تأكيد تغيير رقم الهاتف',
            'title' => 'تأكيد تغيير رقم الهاتف',
            'intro' => 'تلقّينا طلبًا لتغيير رقم الهاتف المرتبط بحسابك. استخدم رمز التحقق التالي لتأكيد التغيير.',
        ],
        'login' => [
            'subject' => 'رمز تسجيل الدخول',
            'title' => 'رمز تسجيل الدخول',
            'intro' => 'تم إدخال كلمة المرور الصحيحة لحسابك. استخدم رمز التحقق التالي لإكمال تسجيل الدخول. إذا لم تكن أنت، غيّر كلمة المرور فورًا.',
        ],
        'step_up' => [
            'subject' => 'رمز تأكيد الهوية',
            'title' => 'تأكيد الهوية',
            'intro' => 'طُلب تأكيد هويتك لإجراء حساس على حسابك. استخدم رمز التحقق التالي لإكمال الإجراء. إذا لم تكن أنت، غيّر كلمة المرور فورًا.',
        ],
    ];

    private const FALLBACK = [
        'subject' => 'رمز التحقق',
        'title' => 'رمز التحقق',
        'intro' => 'استخدم رمز التحقق التالي لإكمال العملية المطلوبة.',
    ];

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
        return new Envelope(
            subject: $this->presentation()['subject'],
        );
    }

    public function content(): Content
    {
        $presentation = $this->presentation();

        return new Content(
            view: 'emails.otp',
            with: [
                'brand' => config('app.name'),
                'title' => $presentation['title'],
                'intro' => $presentation['intro'],
                'expirationText' => $this->expirationText(),
            ],
        );
    }

    public function attachments(): array
    {
        return [];
    }

    /**
     * @return array{subject: string, title: string, intro: string}
     */
    private function presentation(): array
    {
        return self::PURPOSES[$this->purpose] ?? self::FALLBACK;
    }

    /**
     * The configured lifetime ($expiration, in minutes) as Arabic text with the
     * grammatically correct counted noun.
     */
    private function expirationText(): string
    {
        $minutes = $this->expiration;

        return match (true) {
            $minutes === 1 => 'دقيقة واحدة',
            $minutes === 2 => 'دقيقتين',
            $minutes >= 3 && $minutes <= 10 => "{$minutes} دقائق",
            default => "{$minutes} دقيقة",
        };
    }
}
