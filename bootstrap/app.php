<?php

use App\Exceptions\ApiException;
use App\Http\Middleware\EnsureAdminIsActive;
use App\Http\Middleware\EnsureDriverApproved;
use App\Http\Middleware\EnsureUserType;
use App\Http\Middleware\RecordDeviceRisk;
use App\Http\Middleware\RedirectToInstaller;
use App\Http\Middleware\SetApiLocale;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Admin panel (Blade, session auth, guard "admin").
            Route::middleware('web')->prefix('admin')->name('admin.')->group(base_path('routes/admin.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'user.type' => EnsureUserType::class,
            'driver.approved' => EnsureDriverApproved::class,
            'admin.active' => EnsureAdminIsActive::class,
        ]);

        $middleware->web(prepend: [RedirectToInstaller::class]);
        $middleware->api(prepend: [RedirectToInstaller::class, SetApiLocale::class], append: [RecordDeviceRisk::class]);

        // Unauthenticated admin-panel visitors go to the admin login page.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('admin*') ? route('admin.login') : null);
        $middleware->redirectUsersTo(fn (Request $request) => $request->is('admin*') ? route('admin.dashboard') : '/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['db_password']); // installer form

        /*
         * API errors use the ApiResponse envelope ({success:false, message, errors?, error_code?})
         * so the apps can handle every failure in one Dio interceptor.
         */
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                // Admin panel: business-rule failures become a flash message on the previous page.
                if ($e instanceof ApiException) {
                    return back()->withInput()
                        ->with('error', $e->getMessage())
                        ->with('error_details', $e->errors['blockers'] ?? []);
                }

                return null; // Default rendering for everything else.
            }

            if ($e instanceof ApiException) {
                return response()->json(array_filter([
                    'success' => false,
                    'message' => $e->getMessage(),
                    'error_code' => $e->errorCode,
                    'errors' => $e->errors ?: null,
                    'data' => $e->data ?: null,
                ], fn ($value) => $value !== null), $e->status);
            }

            [$status, $message, $code, $errors] = match (true) {
                $e instanceof ValidationException => [422, $e->getMessage(), 'validation_error', $e->errors()],
                $e instanceof AuthenticationException => [401, __('Unauthenticated.'), 'unauthenticated', []],
                $e instanceof ModelNotFoundException,
                $e instanceof NotFoundHttpException => [404, __('Resource not found.'), 'not_found', []],
                $e instanceof ThrottleRequestsException => [429, __('Too many requests. Please slow down.'), 'too_many_requests', []],
                $e instanceof DomainException => [409, $e->getMessage(), 'invalid_state', []], // e.g. illegal ride status transition
                $e instanceof HttpExceptionInterface => [$e->getStatusCode(), $e->getMessage() ?: __('Request failed.'), null, []],
                default => [500, config('app.debug') ? $e->getMessage() : __('Something went wrong. Please try again.'), 'server_error', []],
            };

            return response()->json(array_filter([
                'success' => false,
                'message' => $message,
                'error_code' => $code,
                'errors' => $errors ?: null,
            ], fn ($value) => $value !== null), $status);
        });
    })->create();
