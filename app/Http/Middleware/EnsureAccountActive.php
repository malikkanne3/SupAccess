<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un compte désactivé par l'administration perd l'accès tout de suite,
 * même si la personne est déjà connectée (la session existante est fermée).
 */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->actif) {
            $portail = User::urlConnexion($user->role);
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                abort(403, 'Compte désactivé.');
            }

            return redirect($portail)->withErrors(['email' => 'Ce compte est désactivé. Contactez la direction.']);
        }

        return $next($request);
    }
}
