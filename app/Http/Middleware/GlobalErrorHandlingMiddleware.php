<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class GlobalErrorHandlingMiddleware
{
    /**
     * Catch unhandled exceptions in the API pipeline and return consistent JSON errors.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        try {
            return $next($request);
        } catch (Throwable $e) {
            return self::renderException($request, $e);
        }
    }

    /**
     * Render an unhandled API exception into a consistent JSON response.
     */
    public static function renderException(Request $request, Throwable $e): JsonResponse
    {
        if ($e instanceof ValidationException) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], $e->status);
        }

        if ($e instanceof AuthenticationException) {
            return response()->json([
                'error' => 'Unauthenticated.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        if ($e instanceof AuthorizationException) {
            return response()->json([
                'error' => $e->getMessage() !== '' ? $e->getMessage() : 'Forbidden.',
            ], Response::HTTP_FORBIDDEN);
        }

        if ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException) {
            return response()->json([
                'error' => 'Resource not found.',
            ], Response::HTTP_NOT_FOUND);
        }

        if ($e instanceof MethodNotAllowedHttpException) {
            return response()->json([
                'error' => 'Method not allowed.',
            ], Response::HTTP_METHOD_NOT_ALLOWED);
        }

        if ($e instanceof HttpExceptionInterface) {
            return self::httpErrorResponse($e);
        }

        Log::error('Unhandled API exception', [
            'exception' => $e::class,
            'message' => $e->getMessage(),
            'path' => $request->path(),
            'method' => $request->method(),
        ]);

        return response()->json([
            'error' => config('app.debug') ? $e->getMessage() : 'Internal server error.',
        ], Response::HTTP_INTERNAL_SERVER_ERROR);
    }

    /**
     * Build a JSON error response for generic HTTP exceptions.
     */
    private static function httpErrorResponse(HttpExceptionInterface $exception): JsonResponse
    {
        $message = $exception->getMessage();

        return response()->json([
            'error' => $message !== '' ? $message : 'HTTP error.',
        ], $exception->getStatusCode());
    }
}
