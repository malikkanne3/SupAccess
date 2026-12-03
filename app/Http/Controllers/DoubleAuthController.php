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
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Deuxième étape de connexion de l'administrateur : saisie du code reçu par e-mail. */
class DoubleAuthController extends Controller
{
    /** Administrateur qui a validé son mot de passe et attend son code (jamais connecté à ce stade). */
    private function candidat(Request $request): ?User
    {
        $id = $request->session()->get('2fa.user_id');

        return $id ? User::where('id', $id)->where('role', User::ADMIN)->where('actif', true)->first() : null;
    }

    public function formulaire(Request $request)
    {
        $u = $this->candidat($request);
        if (! $u) {
            return redirect('/connexion');
        }

        return Inertia::render('Auth/Verification', [
            'email' => DoubleAuthentification::masquer($u->email),
            'duree' => DoubleAuthentification::DUREE_MINUTES,
            'renvoi_dans' => DoubleAuthentification::secondesAvantRenvoi($u),
            'statut' => $request->session()->get('statut'),
        ]);
    }

    public function verifier(Request $request)
    {
        $u = $this->candidat($request);
        if (! $u) {
            return redirect('/connexion');
        }

        $request->merge(['code' => preg_replace('/\s+/', '', (string) $request->input('code'))]);
        $data = $request->validate(['code' => ['required', 'digits:6']], [
            'code.required' => 'Saisissez le code reçu par e-mail.',
            'code.digits' => 'Le code contient 6 chiffres.',
        ]);

        switch (DoubleAuthentification::verifier($u, $data['code'])) {
            case 'ok':
                return $this->ouvrir($request, $u);
            case 'incorrect':
                throw ValidationException::withMessages(['code' => 'Code incorrect. Il vous reste '.DoubleAuthentification::essaisRestants($u).' essai(s).']);
            case 'expire':
                throw ValidationException::withMessages(['code' => 'Ce code a expiré. Demandez-en un nouveau avec « Renvoyer le code ».']);
            default:
                $request->session()->forget('2fa');

                return redirect(Portails::url(User::ADMIN))->withErrors(['email' => 'Trop de codes incorrects. Reconnectez-vous pour recevoir un nouveau code.']);
        }
    }

    public function renvoyer(Request $request)
    {
        $u = $this->candidat($request);
        if (! $u) {
            return redirect('/connexion');
        }
        if (DoubleAuthentification::secondesAvantRenvoi($u) > 0) {
            throw ValidationException::withMessages(['code' => 'Patientez quelques secondes avant de demander un nouveau code.']);
        }
        if (! DoubleAuthentification::envoyer($u, $request)) {
            throw ValidationException::withMessages(['code' => "Impossible d'envoyer le code pour le moment. Réessayez dans quelques instants."]);
        }

        return redirect('/verification')->with('statut', 'Un nouveau code vient de vous être envoyé.');
    }

    public function annuler(Request $request)
    {
        if ($u = $this->candidat($request)) {
            DoubleAuthentification::effacer($u);
        }
        $request->session()->forget('2fa');

        return redirect(Portails::url(User::ADMIN));
    }

    private function ouvrir(Request $request, User $u)
    {
        Auth::login($u);   // pas de « se souvenir de moi » pour l'administrateur : le code est exigé à chaque connexion
        $request->session()->forget('2fa');
        $request->session()->regenerate();
        Cookie::queue('portail', User::ADMIN, 60 * 24 * 90);
        SecuriteConnexion::ouvrirSession($request, $u);
        Journal::noter('connexion', 'Connexion sur le portail admin (double authentification validée).', null, $u);

        return redirect()->intended('/tableau-de-bord');
    }
}
