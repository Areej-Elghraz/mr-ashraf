<?php

namespace App\Support\Fcm;

use Illuminate\Container\Attributes\Bind;

/**
 * OAuth2 access token for the FCM HTTP v1 API (scope firebase.messaging).
 */
#[Bind(GoogleServiceAccountTokenProvider::class)]
interface FcmAccessTokenProvider
{
    /**
     * @throws FcmAuthenticationException with a short, secret-free reason code
     */
    public function accessToken(): string;

    /**
     * Drop the current token and obtain a new one (after FCM answered 401).
     *
     * @throws FcmAuthenticationException
     */
    public function refresh(): string;
}
