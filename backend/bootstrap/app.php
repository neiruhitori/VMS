<?php

use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureEmailIsVerified;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [
            EnsureFrontendRequestsAreStateful::class,
        ]);

        $middleware->alias([
            'verified' => EnsureEmailIsVerified::class,
            'active-user' => EnsureActiveUser::class,
        ]);

        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

if (($environmentPath = getenv('VMS_ENV_PATH')) !== false) {
    $app->useEnvironmentPath($environmentPath);
}

if (($environmentFile = getenv('VMS_ENV_FILE')) !== false) {
    $app->loadEnvironmentFrom($environmentFile);
}

if (($storagePath = getenv('VMS_STORAGE_PATH')) !== false) {
    $app->useStoragePath($storagePath);
}

if (($bootstrapPath = getenv('VMS_BOOTSTRAP_PATH')) !== false) {
    $app->useBootstrapPath($bootstrapPath);
}

return $app;
