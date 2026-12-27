<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trustProxies(at: '*');
    })
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->throttleApi();

        $middleware->alias([
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,

            'locale' => \App\Http\Middleware\SetLocale::class,

            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,

            'check-registration' => \App\Http\Middleware\CheckIfRegistrationIsAllowed::class,

            'project-token' => \App\Http\Middleware\EnsureProjectToken::class,
            'project-view' => \App\Http\Middleware\EnsureUserCanViewProject::class,
            'project-owner-or-admin' => \App\Http\Middleware\EnsureUserIsProjectOwnerOrAdmin::class,
            'project-owner' => \App\Http\Middleware\EnsureUserIsProjectOwner::class,

            'sprint-started' => \App\Http\Middleware\EnsureSprintIsStarted::class,
            'sprint-archived' => \App\Http\Middleware\EnsureSprintIsArchived::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Always answer API requests with JSON, also when the client sends no Accept header
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );

        // Do not expose model class names in 404 responses
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) return response()->json(['message' => 'Resource not found.'], 404);
        });
    })->create();
