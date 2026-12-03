<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Une seule session active par compte : si le compte s'est connecté ailleurs depuis, cette session est fermée.
 * Les comptes qui ne se sont pas encore reconnectés depuis la mise en place (session_token vide) ne sont pas concernés.
 */
class EnsureSingleSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->session_token !== null) {
            $jeton = $request->session()->get('session_unique');

            // Retour via « Rester connecté » : cette connexion prend la place (sans mail, c'est la même personne qui revient).
            if ($jeton === null && Auth::viaRemember()) {
                $jeton = Str::random(40);
                $request->session()->put('session_unique', $jeton);
                User::whereKey($user->id)->update(['session_token' => $jeton, 'derniere_activite_at' => now()]);
                $user->session_token = $jeton;
            }

            if ($jeton !== $user->session_token) {
                $portail = User::urlConnexion($user->role);
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                $request->session()->flash('statut', 'Vous avez été déconnecté : votre compte vient d\'être ouvert sur un autre appareil.');

                return $request->expectsJson()
                    ? response()->json(['redirection' => $portail], 401)
                    : redirect($portail);
            }

            // Activité récente (une écriture par minute au plus) : sert à savoir si une session est encore ouverte.
            if (! $user->derniere_activite_at || $user->derniere_activite_at->lt(now()->subMinute())) {
                User::whereKey($user->id)->update(['derniere_activite_at' => now()]);
            }
        }

        return $next($request);
    }
}
