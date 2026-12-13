<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            \App\Http\Middleware\PreventSharedPageCache::class,
        ]);
        $middleware->alias([
            'dept.scope'  => \App\Http\Middleware\EnsureDepartmentScope::class,
            'admin.only'  => \App\Http\Middleware\EnsureAdminRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // 419 CSRF token mismatch — session expired or stale page.
        // Note: Laravel's Handler::prepareException converts TokenMismatchException into HttpException(419),
        // so we intercept HttpException with code 419 to reliably handle both.
        $handle419 = function (\Throwable $e, \Illuminate\Http\Request $request) {
            if ($request->is('preview-error/*')) {
                return null;
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Your session has expired. Please refresh the page and try again.',
                ], 419);
            }

            if ($request->is('loa/*') || $request->is('loa')) {
                return redirect()
                    ->route('student.identity')
                    ->withErrors(['email' => 'Your session expired. Please enter your email to continue.']);
            }

            if (auth()->check()) {
                return redirect()->back()
                    ->with('error', 'Your page security token expired or was refreshed in another window. The page has been reloaded — please try your action again.');
            }

            return redirect()
                ->route('login')
                ->withErrors(['email' => 'Your session expired. Please log in again.']);
        };

        $exceptions->render(function (\Illuminate\Session\TokenMismatchException $e, \Illuminate\Http\Request $request) use ($handle419) {
            return $handle419($e, $request);
        });

        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, \Illuminate\Http\Request $request) use ($handle419) {
            if ($e->getStatusCode() === 419) {
                return $handle419($e, $request);
            }
            return null;
        });

        // 403 Access Restricted — for authenticated staff in browser, redirect back with friendly error banner
        $handle403 = function (\Throwable $e, \Illuminate\Http\Request $request) {
            if (app()->runningUnitTests() || $request->is('preview-error/*') || $request->expectsJson()) {
                return null;
            }

            if (auth()->check()) {
                $message = $e->getMessage() ?: 'You do not have permission to view this page or perform this action.';
                $previous = url()->previous();
                if (empty($previous)
                    || $previous === $request->fullUrl()
                    || str_ends_with(parse_url($previous, PHP_URL_PATH) ?? '', '/approve')
                    || str_ends_with(parse_url($previous, PHP_URL_PATH) ?? '', '/reject')
                    || str_ends_with(parse_url($previous, PHP_URL_PATH) ?? '', '/discontinue')
                    || str_ends_with(parse_url($previous, PHP_URL_PATH) ?? '', '/reopen')
                    || str_ends_with(parse_url($previous, PHP_URL_PATH) ?? '', '/returned')
                    || str_ends_with(parse_url($previous, PHP_URL_PATH) ?? '', '/did-not-enroll')
                ) {
                    $previous = route('staff.pipeline');
                }
                return redirect()->to($previous)->with('error', $message);
            }

            return null;
        };

        $exceptions->render(function (\Illuminate\Auth\Access\AuthorizationException $e, \Illuminate\Http\Request $request) use ($handle403) {
            return $handle403($e, $request);
        });

        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e, \Illuminate\Http\Request $request) use ($handle403) {
            return $handle403($e, $request);
        });
    })
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('loa:send-return-reminders')->dailyAt('08:00');
        $schedule->command('loa:send-exceeded-notices')->dailyAt('08:05');
    })
    ->create();
