<?php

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
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'permission' => \App\Http\Middleware\CheckPermission::class,
        ]);
        $middleware->prependToGroup('api', \App\Http\Middleware\DecodeIdsMiddleware::class);

		$middleware->appendToGroup('api', \App\Http\Middleware\TenantMiddleware::class);
		$middleware->appendToGroup('api', \App\Http\Middleware\UpdateUserLastSeen::class);
        $middleware->priority([
            \Illuminate\Foundation\Http\Middleware\HandlePreflightRequests::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
            \Illuminate\Routing\Middleware\ThrottleRequests::class,
            \Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class,
            \Illuminate\Foundation\Http\Middleware\ValidatePostSize::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Session\Middleware\AuthenticateSession::class,
            \Illuminate\Auth\Middleware\Authenticate::class,
            \App\Http\Middleware\TenantMiddleware::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \Illuminate\Auth\Middleware\Authorize::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Rapport automatique des exceptions par email (asynchrone + rate limited)
        $exceptions->report(function (\Throwable $e) {
            \App\Exceptions\ExceptionMailReporter::report($e);
        });
    })->withCommands([
        __DIR__.'/../app/Console/Commands',
    ])->withSchedule(function (\Illuminate\Console\Scheduling\Schedule $schedule) {
        $schedule->command('factures:generer-recurrentes')->dailyAt('02:00');
        $schedule->command('factures:check-overdue')->dailyAt('01:00');
        $schedule->command('devis:check-relances')->dailyAt('01:30');
        $schedule->command('cheques:check-due')->dailyAt('00:30');
        $schedule->command('depenses:check-reminders')->dailyAt('08:00');
        $schedule->command('stock:check-alerts')->hourly();
    })->create();
