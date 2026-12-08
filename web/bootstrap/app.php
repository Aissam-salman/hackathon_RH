<?php

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // People get a branded error page instead of the framework's; JSON clients keep JSON,
        // and local debugging keeps the full stack trace for server errors.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();
            $handled = [403, 404, 419, 429, 500, 503];
            if ($request->expectsJson() || ! in_array($status, $handled, true) || ($status >= 500 && config('app.debug'))) {
                return $response;
            }
            if ($status === 419) {
                return back()->withErrors(['session' => 'La page a expiré, merci de réessayer.']);
            }

            return Inertia::render('error', [
                'status' => $status,
                'signedIn' => $request->user() !== null,
            ])->toResponse($request)->setStatusCode($status);
        });
    })->create();
