<?php

use App\Http\Middleware\AuthenticateToken;
use App\Http\Middleware\AuthorizeRoles;
use App\Http\Middleware\CorsMiddleware;
use App\Http\Middleware\GlobalErrorHandlingMiddleware;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ValidateInputMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->append(CorsMiddleware::class);

        $middleware->alias([
            'global.error' => GlobalErrorHandlingMiddleware::class,
            'validate.input' => ValidateInputMiddleware::class,
            'authenticate.token' => AuthenticateToken::class,
            'authorize.roles' => AuthorizeRoles::class,
        ]);

        $middleware->redirectGuestsTo(
            fn (Request $request): ?string => ($request->is('api/*') || $request->expectsJson()) ? null : route('login'),
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return GlobalErrorHandlingMiddleware::renderException($request, $e);
            }

            return null;
        });
    })->create();
