<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\DoubleAuthentification;
use App\Services\Journal;
use App\Services\Portails;
use App\Services\SecuriteConnexion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Deuxième étape de connexion de l'administrateur : saisie du code reçu par e-mail. */
class DoubleAuthController extends Controller
{
    public function formulaire(Request $request)
    {
        $u = DoubleAuthentification::utilisateur($request);
        if (! $u) {
            return redirect(Portails::url(User::ADMIN))->with('statut', 'Votre vérification a expiré : reconnectez-vous.');
        }

        [$avant, $domaine] = array_pad(explode('@', $u->email, 2), 2, '');

        return Inertia::render('Auth/CodeVerification', [
            'action' => DoubleAuthentification::url(),
            'email' => Str::substr($avant, 0, 2).str_repeat('•', max(2, strlen($avant) - 2)).'@'.$domaine,
            'minutes' => DoubleAuthentification::MINUTES,
            'attente' => DoubleAuthentification::secondesAvantRenvoi($request),
            'renvoye' => (bool) $request->session()->get('renvoye'),
        ])->toResponse($request)->header('X-Robots-Tag', 'noindex, nofollow, noarchive');
    }

    public function verifier(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'string']], ['code.required' => 'Saisissez le code à 6 chiffres reçu par e-mail.']);

        try {
            $u = DoubleAuthentification::verifier($request, $data['code']);
        } catch (ValidationException $e) {
            // Tentative annulée (expirée ou trop d'essais) : retour à la première étape.
            if (! DoubleAuthentification::etat($request)) {
                return redirect(Portails::url(User::ADMIN))->with('statut', collect($e->errors())->flatten()->first());
            }
            throw $e;
        }

        $remember = (bool) DoubleAuthentification::etat($request)['remember'];
        $request->session()->forget('double_auth');

        Auth::login($u, $remember);
        $request->session()->regenerate();
        SecuriteConnexion::ouvrirSession($request, $u);
        Journal::noter('connexion', 'Connexion sur le portail admin (vérification en deux étapes réussie).', null, $u);
        Cookie::queue('portail', User::ADMIN, 60 * 24 * 90);

        return redirect()->intended('/tableau-de-bord');
    }

    public function renvoyer(Request $request)
    {
        $u = DoubleAuthentification::utilisateur($request);
        if (! $u) {
            return redirect(Portails::url(User::ADMIN))->with('statut', 'Votre vérification a expiré : reconnectez-vous.');
        }
        if (DoubleAuthentification::secondesAvantRenvoi($request) > 0) {
            throw ValidationException::withMessages(['code' => 'Patientez un instant avant de demander un nouveau code.']);
        }

        DoubleAuthentification::demarrer($request, $u, (bool) DoubleAuthentification::etat($request)['remember']);

        return redirect(DoubleAuthentification::url())->with('renvoye', true);
    }
}
