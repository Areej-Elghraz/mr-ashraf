<?php

namespace App\Support\Fcm;

use RuntimeException;

/**
 * No access token could be obtained. The message is a short reason code only: it never
 * carries a credential, a token, a file path or a response body (no previous exception is
 * chained for the same reason).
 */
class FcmAuthenticationException extends RuntimeException {}
