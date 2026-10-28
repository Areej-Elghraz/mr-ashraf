<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * An authentication-flow outcome the client must branch on: the standard error envelope plus a
 * machine-readable `errors.code` (bootstrap/app.php). Messages are Arabic like every API message.
 */
class AuthFlowException extends HttpException
{
    public const MESSAGES = [
        'UNAUTHENTICATED' => 'يجب تسجيل الدخول أولاً.',
        'SESSION_EXPIRED' => 'انتهت الجلسة. يرجى تسجيل الدخول مرة أخرى.',
        'SESSION_REVOKED' => 'تم إنهاء الجلسة. يرجى تسجيل الدخول مرة أخرى.',
        'OTP_REQUIRED' => 'يرجى إدخال رمز التحقق المرسل إلى بريدك الإلكتروني.',
        'LOGIN_CHALLENGE_INVALID' => 'انتهت صلاحية خطوة التحقق. يرجى تسجيل الدخول مرة أخرى.',
        'OTP_INVALID' => 'رمز التحقق غير صحيح أو منتهي الصلاحية.',
        'OTP_LOCKED' => 'تم إيقاف التحقق مؤقتًا بسبب محاولات خاطئة كثيرة.',
        'OTP_RESEND_COOLDOWN' => 'يرجى الانتظار قبل طلب رمز تحقق جديد.',
        'OTP_RESEND_LIMIT' => 'تم الوصول إلى الحد الأقصى لإعادة إرسال الرمز. يرجى تسجيل الدخول من جديد.',
        'OTP_SEND_LIMIT' => 'تم إرسال رموز تحقق كثيرة. يرجى المحاولة لاحقًا.',
        'OTP_DELIVERY_FAILED' => 'تعذر إرسال رمز التحقق إلى البريد الإلكتروني. يرجى المحاولة مرة أخرى بعد قليل.',
        'RECENT_AUTH_REQUIRED' => 'يرجى تأكيد هويتك أولاً.',
        'ORIGIN_NOT_ALLOWED' => 'مصدر الطلب غير مسموح به.',
        'BEARER_NOT_ALLOWED' => 'تسجيل الدخول بالرموز غير متاح من لوحة التحكم.',
        'LOGIN_LOCKED' => 'تم إرسال محاولات دخول كثيرة. يرجى المحاولة لاحقًا.',
        'SESSION_CONFIG_UNSAFE' => 'تسجيل الدخول للوحة التحكم غير متاح حاليًا بسبب إعدادات الخادم.',
    ];

    /**
     * @param  array<string, mixed>  $extra  additional `errors` keys (e.g. retry_after_seconds)
     */
    public function __construct(
        public readonly string $errorCode,
        int $status,
        public readonly array $extra = [],
        array $headers = [],
    ) {
        parent::__construct($status, self::MESSAGES[$errorCode] ?? 'الطلب غير صالح.', null, $headers);
    }

    public static function unauthorized(string $code): self
    {
        return new self($code, 401);
    }

    public static function forbidden(string $code): self
    {
        return new self($code, 403);
    }

    public static function tooManyAttempts(string $code, int $retryAfter): self
    {
        $retryAfter = max(1, $retryAfter);

        return new self($code, 429, ['retry_after_seconds' => $retryAfter], ['Retry-After' => $retryAfter]);
    }

    /**
     * @return array<string, mixed>
     */
    public function errors(): array
    {
        return ['code' => $this->errorCode] + $this->extra;
    }
}
