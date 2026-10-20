<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public catalog routes (S7): no response may be cached (`Cache-Control: private, no-store`),
 * including 404 and 429. A 429 rendered by the application's exception handler (errors.
 * retry_after_seconds) also gets the matching Retry-After header. Runs outside the route
 * throttle, so it sees the already rendered throttle response.
 */
class CatalogResponseHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('Cache-Control', 'private, no-store');

        if ($response->getStatusCode() === 429 && ! $response->headers->has('Retry-After')) {
            $retryAfter = json_decode((string) $response->getContent(), true)['errors']['retry_after_seconds'] ?? null;
            if (is_int($retryAfter)) {
                $response->headers->set('Retry-After', (string) max(0, $retryAfter));
            }
        }

        return $response;
    }
}
