<?php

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
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trustProxies(at: '*');
        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
        ]);
        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureRole::class,
            'actif' => \App\Http\Middleware\EnsureAccountActive::class,
            'session_unique' => \App\Http\Middleware\EnsureSingleSession::class,
        ]);
        // Un visiteur qui demande une zone protégée est envoyé vers la connexion de CETTE zone.
        // Un visiteur n'est jamais renvoyé vers une adresse secrète. Le personnel (gestionnaire, admin) retrouve son portail
        // grâce à un cookie posé sur son navigateur à sa connexion ; tous les autres vont sur la connexion publique.
        $middleware->redirectGuestsTo(fn (Request $request) => \App\Services\Portails::url(
            in_array($request->cookie('portail'), ['admin', 'gestionnaire'], true) ? $request->cookie('portail') : null
        ));
        $middleware->redirectUsersTo('/tableau-de-bord');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
