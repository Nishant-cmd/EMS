<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CorsMiddleware
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $config = config('cors', []);

        $origin = $request->headers->get('Origin');
        $allowedOrigins = (array) $config['allowed_origins'] ?? [];
        $allowedPatterns = (array) $config['allowed_origins_patterns'] ?? [];
        $allowedMethods = (array) $config['allowed_methods'] ?? ['*'];
        $allowedHeaders = (array) $config['allowed_headers'] ?? ['*'];
        $exposedHeaders = (array) $config['exposed_headers'] ?? [];
        $maxAge = (int) ($config['max_age'] ?? 0);
        $supportsCredentials = (bool) ($config['supports_credentials'] ?? false);

        $response = $next($request);

        if ($this->isOriginAllowed($origin, $allowedOrigins, $allowedPatterns)) {
            $response->headers->set('Access-Control-Allow-Origin', $origin);
        }

        if ($supportsCredentials) {
            $response->headers->set('Access-Control-Allow-Credentials', 'true');
        }

        $response->headers->set('Access-Control-Allow-Methods', implode(',', $allowedMethods));
        $response->headers->set('Access-Control-Allow-Headers', implode(',', $allowedHeaders));

        if (! empty($exposedHeaders)) {
            $response->headers->set('Access-Control-Expose-Headers', implode(',', $exposedHeaders));
        }

        if ($maxAge > 0) {
            $response->headers->set('Access-Control-Max-Age', (string) $maxAge);
        }

        if ($request->isMethod('OPTIONS')) {
            return $response->setStatusCode(Response::HTTP_NO_CONTENT);
        }

        return $response;
    }

    /**
     * Determine whether the request origin is allowed by the CORS config.
     */
    protected function isOriginAllowed(?string $origin, array $allowedOrigins, array $allowedPatterns): bool
    {
        if ($origin === null) {
            return false;
        }

        if (in_array($origin, $allowedOrigins, true)) {
            return true;
        }

        foreach ($allowedPatterns as $pattern) {
            if (preg_match($pattern, $origin) === 1) {
                return true;
            }
        }

        return false;
    }
}
