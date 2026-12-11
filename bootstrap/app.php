<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // Private channels (live delivery location) — POST /broadcasting/auth with the web session.
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['middleware' => ['web', 'auth', 'throttle:gps-feed']])
    ->withMiddleware(function (Middleware $middleware): void {
        // Payment providers cannot send a CSRF token; webhooks are verified server-to-server instead.
        $middleware->validateCsrfTokens(except: ['webhooks/*']);
        // HTTPS redirect, HSTS and browser security headers on every response.
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
