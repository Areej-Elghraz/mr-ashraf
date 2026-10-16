<?php

namespace App\Support\Fcm;

/**
 * Classified outcome of one FCM send request (see FcmClient):
 * - SENT     FCM accepted the message.
 * - RETRY    DEFINITELY not accepted (no request transferred, or an explicit rejection
 *            that FCM documents as retryable / a configuration rejection) — safe to retry.
 * - FAILED   permanent rejection of this message — never retried.
 * - UNKNOWN  it may have been accepted — never retried (at-most-once).
 * - REAUTH   401: the token was rejected before processing; refresh it and resend once.
 */
final readonly class FcmSendResult
{
    public const SENT = 'sent';

    public const RETRY = 'retry';

    public const FAILED = 'failed';

    public const UNKNOWN = 'unknown';

    public const REAUTH = 'reauth';

    private function __construct(
        public string $outcome,
        public string $code,
        public ?int $retryAfterSeconds = null,
    ) {}

    public static function sent(): self
    {
        return new self(self::SENT, 'sent');
    }

    public static function retry(string $code, ?int $retryAfterSeconds = null): self
    {
        return new self(self::RETRY, $code, $retryAfterSeconds);
    }

    public static function failed(string $code): self
    {
        return new self(self::FAILED, $code);
    }

    public static function unknown(string $code): self
    {
        return new self(self::UNKNOWN, $code);
    }

    public static function reauth(): self
    {
        return new self(self::REAUTH, 'unauthenticated');
    }
}
