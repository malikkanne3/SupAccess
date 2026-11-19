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
        ]);
        // Un visiteur qui demande une zone protégée est envoyé vers la connexion de CETTE zone.
        $middleware->redirectGuestsTo(fn (Request $request) => match (true) {
            $request->is('admin', 'admin/*') => '/admin/connexion',
            $request->is('demandes', 'demandes/*', 'categories', 'categories/*', 'pannes', 'pannes/*', 'equipements/creer', 'equipements/*/modifier') => '/gestionnaire/connexion',
            default => '/connexion',
        });
        $middleware->redirectUsersTo('/tableau-de-bord');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
