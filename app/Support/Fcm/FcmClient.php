<?php

namespace App\Support\Fcm;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\NetworkTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * One FCM HTTP v1 `messages:send` request, classified for the at-most-once policy.
 *
 * Retried (FcmSendResult::RETRY) ONLY when FCM certainly did not accept the message:
 * - no request byte was sent: the connection was never established (DNS, TCP, TLS,
 *   connect timeout — see classifyTransportFailure);
 * - it was refused before processing: any 429 (rate limited), 503 UNAVAILABLE with FCM's
 *   own error body, 403/404 (project / permission configuration).
 * 401 asks for a token refresh (REAUTH). Any other 4xx except 408 is a permanent rejection
 * of this message. Everything else — 408 (the request may have been read), 500 INTERNAL,
 * 502, 504, any other 5xx, a 503 without FCM's error body (a proxy may have forwarded the
 * request), a 3xx (redirects are not followed), a timeout or error after the connection was
 * established, an unreadable response — is UNKNOWN: FCM may have accepted it, so it is
 * never retried.
 *
 * Transport: every call builds its own Guzzle client and cURL handle (Laravel creates a new
 * handler stack per request), so no connection is reused between two pushes.
 */
class FcmClient
{
    private const ENDPOINT = 'https://fcm.googleapis.com/v1/projects/%s/messages:send';

    /** Connection-phase cURL errors (Guzzle 7 only; Guzzle 8 types them as ConnectException). */
    private const NOT_SENT_CURL_ERRORS = [5, 6, 7, 35, 51, 60, 83, 90, 91, 97, 98];

    /** Bounds for the configured timeouts (seconds); invalid, zero or negative => default. */
    public const CONNECT_TIMEOUT = ['default' => 3.0, 'min' => 1.0, 'max' => 10.0];

    public const REQUEST_TIMEOUT = ['default' => 10.0, 'min' => 2.0, 'max' => 20.0];

    /**
     * Connect timeout for FCM and the OAuth2 token request (config services.fcm.connect_timeout).
     */
    public static function connectTimeout(): float
    {
        return self::bounded(config('services.fcm.connect_timeout'), self::CONNECT_TIMEOUT);
    }

    /**
     * Total timeout of one request, connect included (config services.fcm.timeout). Never
     * shorter than the connect timeout.
     */
    public static function requestTimeout(): float
    {
        return max(self::bounded(config('services.fcm.timeout'), self::REQUEST_TIMEOUT), self::connectTimeout());
    }

    /**
     * @param  array{default: float, min: float, max: float}  $bounds
     */
    private static function bounded(mixed $value, array $bounds): float
    {
        if (! is_numeric($value) || (float) $value <= 0) {
            return $bounds['default'];
        }

        return min(max((float) $value, $bounds['min']), $bounds['max']);
    }

    /**
     * @param  array<string, mixed>  $message  the FCM `message` object
     */
    public function send(array $message, #[\SensitiveParameter] string $accessToken): FcmSendResult
    {
        try {
            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->asJson()
                ->withoutRedirecting()
                ->connectTimeout(self::connectTimeout())
                ->timeout(self::requestTimeout())
                ->post($this->endpoint(), ['message' => $message]);
        } catch (ConnectionException $e) {
            return $this->classifyTransportFailure($e);
        } catch (Throwable) {
            return FcmSendResult::unknown('exception');
        }

        return $this->classifyResponse($response);
    }

    protected function endpoint(): string
    {
        return sprintf(self::ENDPOINT, rawurlencode((string) config('services.fcm.project_id')));
    }

    /**
     * Laravel wraps every response-less Guzzle transfer failure in a ConnectionException
     * (the Guzzle exception is the previous one; failures that carried a response are
     * classified by that response instead).
     *
     * Guzzle 8 raises ConnectException (incl. ConnectTimeoutException) ONLY while the
     * connection is being established — DNS, TCP, TLS, connect timeout — so no request byte
     * was sent. NetworkTimeoutException / NetworkException (send/receive errors, timeout
     * after connecting) mean the request may have been delivered: ambiguous.
     * Guzzle 7 used ConnectException for every response-less cURL error, so there only the
     * cURL error number of a connection-phase failure counts as "not sent".
     */
    private function classifyTransportFailure(ConnectionException $e): FcmSendResult
    {
        $errno = preg_match('/cURL error (\d+)/', $e->getMessage(), $match) ? (int) $match[1] : null;
        $code = $errno === null ? '' : ':'.$errno;

        if ($e->getPrevious() instanceof ConnectException) {
            if (class_exists(NetworkTimeoutException::class) || in_array($errno, self::NOT_SENT_CURL_ERRORS, true)) {
                return FcmSendResult::retry('network_not_sent'.$code);
            }
        }

        return FcmSendResult::unknown('network_ambiguous'.$code);
    }

    private function classifyResponse(Response $response): FcmSendResult
    {
        $status = $response->status();

        if ($response->successful()) {
            return FcmSendResult::sent();
        }

        $error = $this->fcmErrorStatus($response);

        if ($status === 401) {
            return FcmSendResult::reauth();
        }

        // Rate limiting refuses the request before processing, whoever answers it.
        if ($status === 429) {
            return FcmSendResult::retry('http_429', $this->retryAfter($response));
        }

        if ($status === 503 && in_array('UNAVAILABLE', $error, true)) {
            return FcmSendResult::retry('http_503', $this->retryAfter($response));
        }

        if (in_array($status, [403, 404], true)) {
            return FcmSendResult::retry('config_http_'.$status);
        }

        // 408: a server or proxy timed out reading the request — it may have been read.
        if ($status >= 400 && $status < 500 && $status !== 408) {
            return FcmSendResult::failed('http_'.$status);
        }

        return FcmSendResult::unknown('http_'.$status);
    }

    /**
     * FCM's `error.status` plus every `error.details[].errorCode` (empty when the body is
     * not FCM's JSON error, e.g. a proxy page).
     *
     * @return array<int, string>
     */
    private function fcmErrorStatus(Response $response): array
    {
        $error = $response->json('error');

        if (! is_array($error)) {
            return [];
        }

        $codes = isset($error['status']) && is_string($error['status']) ? [$error['status']] : [];

        foreach ((array) ($error['details'] ?? []) as $detail) {
            if (is_array($detail) && isset($detail['errorCode']) && is_string($detail['errorCode'])) {
                $codes[] = $detail['errorCode'];
            }
        }

        return $codes;
    }

    private function retryAfter(Response $response): ?int
    {
        $value = $response->header('Retry-After');

        return ctype_digit($value) ? (int) $value : null;
    }
}
