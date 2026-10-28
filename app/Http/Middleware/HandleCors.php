<?php

namespace App\Http\Middleware;

use App\Support\Auth\AdminSession;
use Closure;
use Illuminate\Http\Middleware\HandleCors as BaseHandleCors;

/**
 * The framework CORS middleware with credentials granted per origin: ONLY the configured Admin
 * SPA origins (exact match) get `Access-Control-Allow-Credentials: true`. The public site and
 * every other allowed origin keep credential-less CORS, so a browser never exposes a
 * credentialed (cookie) response to them, even though they are same-site.
 */
class HandleCors extends BaseHandleCors
{
    public function handle($request, Closure $next)
    {
        foreach (static::$skipCallbacks as $callback) {
            if ($callback($request)) {
                return $next($request);
            }
        }

        if (! $this->hasMatchingPath($request)) {
            return $next($request);
        }

        $options = $this->container['config']->get('cors', []);
        $origin = $request->headers->get('Origin');
        $options['supports_credentials'] = AdminSession::allowsOrigin($origin)
            && in_array($origin, (array) ($options['allowed_origins'] ?? []), true);

        $this->cors->setOptions($options);

        if ($this->cors->isPreflightRequest($request)) {
            $response = $this->cors->handlePreflightRequest($request);

            $this->cors->varyHeader($response, 'Access-Control-Request-Method');

            return $response;
        }

        $response = $next($request);

        if ($request->getMethod() === 'OPTIONS') {
            $this->cors->varyHeader($response, 'Access-Control-Request-Method');
        }

        return $this->cors->addActualRequestHeaders($response, $request);
    }
}
