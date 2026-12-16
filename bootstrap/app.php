<?php

use App\Exceptions\ApiException;
use App\Http\Middleware\RunPendingMigrations;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Create tables on the first request after a deploy (Wasmer runs no migrate step).
        $middleware->prepend(RunPendingMigrations::class);
        $middleware->statefulApi(); // Sanctum SPA cookie auth for the Next.js frontend
        $middleware->throttleApi('api');
        $middleware->trustProxies(at: '*');
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : route('filament.admin.auth.login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Consistent JSON error shape: {"message": "...", "error": {"code": "...", "details": {...}}}
        $json = fn (string $message, string $code, int $status, array $details = []) => response()->json([
            'message' => $message,
            'error' => ['code' => $code, 'details' => (object) $details],
        ], $status);

        $exceptions->render(function (ValidationException $e, Request $request) use ($json) {
            if ($request->is('api/*')) {
                return $json($e->getMessage(), 'validation_failed', $e->status, ['fields' => $e->errors()]);
            }
        });
        $exceptions->render(function (AuthenticationException $e, Request $request) use ($json) {
            if ($request->is('api/*')) {
                return $json('Please log in to continue.', 'unauthenticated', 401);
            }
        });
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) use ($json) {
            if ($request->is('api/*')) {
                return $json('Too many requests. Please slow down.', 'rate_limited', 429,
                    ['retry_after' => $e->getHeaders()['Retry-After'] ?? null]);
            }
        });
        $exceptions->render(function (NotFoundHttpException $e, Request $request) use ($json) {
            if ($request->is('api/*')) {
                return $json($e->getPrevious() instanceof ModelNotFoundException ? 'Not found.' : ($e->getMessage() ?: 'Not found.'), 'not_found', 404);
            }
        });
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($json) {
            if ($request->is('api/*') && ! $e instanceof ApiException) {
                $status = $e->getStatusCode();
                $unverified = $status === 403 && str_contains($e->getMessage(), 'not verified');
                $code = $unverified ? 'email_not_verified' : match ($status) {
                    403 => 'forbidden', 405 => 'method_not_allowed', 419 => 'csrf_mismatch', default => 'http_'.$status,
                };
                $msg = $unverified ? 'Please verify your email address first.' : ($e->getMessage() ?: 'Request failed.');

                return $json($msg, $code, $status);
            }
        });
    })->create();
