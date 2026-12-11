<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [
            \App\Http\Middleware\TrackUserActivity::class,
            \App\Http\Middleware\IncreaseUploadLimits::class,
        ]);

        $middleware->alias([
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
        	'conversation.access' => \App\Http\Middleware\EnforceConversationAccess::class,
        	'trial.check'         => \App\Http\Middleware\CheckTrialExpiration::class,
        ]);
     	$middleware->prependToGroup('web', \App\Http\Middleware\IncreaseUploadLimits::class);
    	$middleware->appendToGroup('web', \App\Http\Middleware\CheckUserBlocked::class);
    	$middleware->appendToGroup('web', \App\Http\Middleware\EnsureSessionIsValid::class);
    	$middleware->appendToGroup('web', \App\Http\Middleware\CheckTrialExpiration::class);
        $middleware->validateCsrfTokens(except: [
        'webhook', // This must match the URL path in your routes
    ]);
    })
	->withSchedule(function (Illuminate\Console\Scheduling\Schedule $schedule) {
         $schedule->command('media:purge-expired')->hourly();
     })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
