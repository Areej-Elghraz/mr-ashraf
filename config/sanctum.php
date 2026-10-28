<?php

use App\Http\Middleware\ValidateAdminCsrfToken;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

return [

    /*
    |--------------------------------------------------------------------------
    | Stateful Domains
    |--------------------------------------------------------------------------
    |
    | Requests from the following domains / hosts will receive stateful API
    | authentication cookies. Typically, these should include your local
    | and production domains which access your API via a frontend SPA.
    |
    */

    // ONLY the hosts of the exact Admin SPA origins (ADMIN_SPA_ORIGINS, also used by
    // App\Support\Auth\AdminSession): no localhost / 127.0.0.1 defaults, so no other client can
    // become stateful. AUTH_SESSION_ENABLED=false ⇒ none (Bearer only).
    'stateful' => filter_var(env('AUTH_SESSION_ENABLED', true), FILTER_VALIDATE_BOOL) ? array_values(array_filter(array_map(
        function (string $origin) {
            $parts = parse_url(rtrim(trim($origin), '/'));

            return isset($parts['host']) ? $parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '') : null;
        },
        explode(',', (string) env('ADMIN_SPA_ORIGINS', 'https://manage8.mrashraf.net'))
    ))) : [],

    /*
    |--------------------------------------------------------------------------
    | Sanctum Guards
    |--------------------------------------------------------------------------
    |
    | This array contains the authentication guards that will be checked when
    | Sanctum is trying to authenticate a request. If none of these guards
    | are able to authenticate the request, Sanctum will use the bearer
    | token that's present on an incoming request for authentication.
    |
    */

    'guard' => ['web'],

    /*
    |--------------------------------------------------------------------------
    | Expiration Minutes
    |--------------------------------------------------------------------------
    |
    | This value controls the number of minutes until an issued token will be
    | considered expired. This will override any values set in the token's
    | "expires_at" attribute, but first-party sessions are not affected.
    |
    */

    'expiration' => null,

    /*
    |--------------------------------------------------------------------------
    | Token Prefix
    |--------------------------------------------------------------------------
    |
    | Sanctum can prefix new tokens in order to take advantage of numerous
    | security scanning initiatives maintained by open source platforms
    | that notify developers if they commit tokens into repositories.
    |
    | See: https://docs.github.com/en/code-security/secret-scanning/about-secret-scanning
    |
    */

    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', ''),

    // No /sanctum/csrf-cookie route: the SPA gets its CSRF token from GET /api/v1/auth/csrf.
    'routes' => false,

    /*
    |--------------------------------------------------------------------------
    | Sanctum Middleware
    |--------------------------------------------------------------------------
    |
    | When authenticating your first-party SPA with Sanctum you may need to
    | customize some of the middleware Sanctum uses while processing the
    | request. You may change the middleware listed below as required.
    |
    */

    'middleware' => [
        'authenticate_session' => AuthenticateSession::class,
        'encrypt_cookies' => EncryptCookies::class,
        'validate_csrf_token' => ValidateAdminCsrfToken::class,
    ],

];
