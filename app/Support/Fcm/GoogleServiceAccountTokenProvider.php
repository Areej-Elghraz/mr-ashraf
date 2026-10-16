<?php

namespace App\Support\Fcm;

use Google\Auth\Credentials\ServiceAccountCredentials;
use Google\Auth\HttpHandler\HttpHandlerFactory;
use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use Throwable;

/**
 * Service-account OAuth2 token through the official google/auth library. The JSON key is
 * read from config('services.fcm.credentials') — a path that FcmCredentials accepts (outside
 * the application and public directories) — only when a token is needed; the token stays in
 * memory for the current run. google/auth's own logger is disabled, redirects are not
 * followed, timeouts are the bounded FCM ones, and failures are reduced to reason codes.
 */
class GoogleServiceAccountTokenProvider implements FcmAccessTokenProvider
{
    public const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private ?string $token = null;

    /**
     * @param  callable|null  $handler  Guzzle handler (tests); null = the real cURL handler
     */
    public function __construct(private $handler = null) {}

    public function accessToken(): string
    {
        return $this->token ??= $this->fetch();
    }

    public function refresh(): string
    {
        $this->token = null;

        return $this->accessToken();
    }

    private function fetch(): string
    {
        $path = (string) config('services.fcm.credentials');

        if (($problem = FcmCredentials::problem($path)) !== null) {
            throw new FcmAuthenticationException($problem);
        }

        try {
            $options = [
                'connect_timeout' => FcmClient::connectTimeout(),
                'timeout' => FcmClient::requestTimeout(),
                'allow_redirects' => false,
            ];

            if ($this->handler !== null) {
                $options['handler'] = HandlerStack::create($this->handler);
            }

            $result = (new ServiceAccountCredentials(self::SCOPE, (string) realpath($path)))
                ->fetchAuthToken(HttpHandlerFactory::build(new Client($options), false));
        } catch (Throwable $e) {
            throw new FcmAuthenticationException('token_request_failed:'.class_basename($e));
        }

        $token = $result['access_token'] ?? null;

        if (! is_string($token) || $token === '') {
            throw new FcmAuthenticationException('token_missing');
        }

        return $token;
    }
}
