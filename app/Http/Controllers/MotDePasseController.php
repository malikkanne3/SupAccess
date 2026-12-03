<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Journal;
use App\Services\SecuriteConnexion;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Mot de passe oublié : lien envoyé par e-mail (mécanisme Laravel, mail aux couleurs de SupAccess). */
class MotDePasseController extends Controller
{
    public function formulaire(Request $request)
    {
        return Inertia::render('Auth/MotDePasseOublie', ['envoye' => (bool) $request->session()->get('envoye')]);
    }

    /** La réponse est toujours la même : on ne révèle jamais si une adresse correspond à un compte. */
    public function envoyer(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email']], [
            'email.required' => 'Saisissez votre adresse e-mail.',
            'email.email' => "Cette adresse e-mail n'est pas valide.",
        ]);

        Password::sendResetLink(['email' => $data['email'], 'actif' => true]);
        Journal::noter('mdp_oublie', "Demande de réinitialisation du mot de passe pour l'adresse {$data['email']}.");

        return redirect('/mot-de-passe-oublie')->with('envoye', true);
    }

    public function reinitialiser(Request $request, string $token)
    {
        return Inertia::render('Auth/MotDePasseReinitialiser', ['token' => $token, 'email' => (string) $request->query('email', '')]);
    }

    public function enregistrer(Request $request)
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'password.required' => 'Choisissez un nouveau mot de passe.',
            'password.min' => 'Le mot de passe doit contenir au moins 8 caractères.',
            'password.confirmed' => 'Les deux mots de passe ne correspondent pas.',
        ]);

        $role = null;
        $statut = Password::reset(
            ['email' => $data['email'], 'password' => $data['password'], 'password_confirmation' => $request->input('password_confirmation'), 'token' => $data['token'], 'actif' => true],
            function (User $user, string $password) use (&$role) {
                $user->forceFill(['password' => Hash::make($password)]);
                $user->setRememberToken(Str::random(60));   // ne renvoie rien : pas de chaînage
                $user->save();
                SecuriteConnexion::debloquer($user);   // compte bloqué après 5 échecs : débloqué par la réinitialisation
                User::whereKey($user->id)->update(['session_token' => Str::random(40)]);   // ferme les sessions ouvertes
                $role = $user->role;
                Journal::noter('mdp_reinitialise', 'Mot de passe réinitialisé par e-mail.', null, $user);
                event(new PasswordReset($user));
            }
        );

        if ($statut !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'Ce lien de réinitialisation est invalide ou a expiré. Faites une nouvelle demande.']);
        }

        return redirect(User::urlConnexion($role))->with('statut', 'Mot de passe modifié. Vous pouvez vous connecter.');
    }
}
