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
        $exceptions->render(function (
            \Illuminate\Session\TokenMismatchException $e,
            \Illuminate\Http\Request $request
        ) {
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

            return redirect()
                ->route('login')
                ->withErrors(['email' => 'Your session expired. Please log in again.']);
        });
    })
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('loa:send-return-reminders')->dailyAt('08:00');
    })
    ->create();
