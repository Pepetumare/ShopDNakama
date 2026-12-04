<?php

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\PrivateNoStore;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->validateCsrfTokens(except: ['webhooks/mercadopago']);
        $middleware->append(PrivateNoStore::class);
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('housekeeping', 'housekeeping/*')
            ? route('housekeeping.login')
            : route('login'));
        $middleware->alias([
            'admin' => AdminMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
