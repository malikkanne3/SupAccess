<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\CourrielFactory;
use App\Services\DoubleAuthentification;
use App\Services\Journal;
use App\Services\Notifier;
use App\Services\SecuriteConnexion;
use App\Services\ReservationService;
use App\Services\PhotoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AuthController extends Controller
{
    /** Portail demandé par la route (demandeur, gestionnaire ou admin). */
    private function portail(Request $request): string
    {
        $portail = (string) $request->route('portail');

        return in_array($portail, User::ROLES, true) ? $portail : User::DEMANDEUR;
    }

    public function showLogin(Request $request)
    {
        $portail = $this->portail($request);
        $reponse = Inertia::render('Auth/Login', [
            'portail' => $portail,
            'action' => '/'.ltrim($request->path(), '/'),   // l'adresse secrète n'est jamais écrite dans le code public
            'statut' => $request->session()->get('statut'),
        ])->toResponse($request);

        // Les portails du personnel ne doivent apparaître dans aucun moteur de recherche.
        return $portail === User::DEMANDEUR ? $reponse : $reponse->header('X-Robots-Tag', 'noindex, nofollow, noarchive');
    }

    /**
     * Chaque portail n'authentifie QUE les comptes de son rôle : un identifiant de demandeur
     * ne peut pas ouvrir le portail administrateur, même avec le bon mot de passe.
     * Le message d'erreur est identique dans tous les cas pour ne rien révéler sur les comptes.
     */
    public function login(Request $request)
    {
        $portail = $this->portail($request);

        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ], [
            'email.required' => 'Saisissez votre adresse e-mail.',
            'email.email' => "Cette adresse e-mail n'est pas valide.",
            'password.required' => 'Saisissez votre mot de passe.',
        ]);

        // 5 essais ratés par minute et par (adresse e-mail, portail, adresse IP).
        $cle = Str::lower($data['email']).'|'.$portail.'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($cle, 5)) {
            $secondes = RateLimiter::availableIn($cle);
            throw ValidationException::withMessages(['email' => "Trop de tentatives. Réessayez dans {$secondes} seconde(s)."]);
        }

        $utilisateur = User::where('email', $data['email'])->where('role', $portail)->first();

        // Compte bloqué après 5 échecs : même avec le bon mot de passe, seule la réinitialisation le débloque.
        if ($utilisateur && $utilisateur->bloque_at) {
            throw ValidationException::withMessages(['email' => 'Ce compte est bloqué après trop de tentatives. Utilisez le lien reçu par e-mail, ou « Mot de passe oublié », pour le débloquer.']);
        }

        if ($utilisateur && ! $utilisateur->actif && Hash::check($data['password'], $utilisateur->password)) {
            throw ValidationException::withMessages(['email' => 'Ce compte est désactivé. Contactez la direction.']);
        }

        // Portail administrateur : le mot de passe seul ne connecte pas, un code reçu par e-mail est exigé ensuite.
        $avecCode = $portail === User::ADMIN && DoubleAuthentification::active();
        $identifiants = ['email' => $data['email'], 'password' => $data['password'], 'role' => $portail, 'actif' => true];
        $valides = $avecCode ? Auth::validate($identifiants) : Auth::attempt($identifiants, $request->boolean('remember'));

        if (! $valides) {
            RateLimiter::hit($cle, 60);
            Journal::noter('connexion_echec', "Connexion refusée sur le portail {$portail} pour l'adresse {$data['email']}.", null, $utilisateur);
            if ($utilisateur && SecuriteConnexion::echec($utilisateur)) {
                throw ValidationException::withMessages(['email' => 'Trop de tentatives : votre compte est bloqué. Un e-mail de réinitialisation vient de vous être envoyé pour le débloquer.']);
            }
            throw ValidationException::withMessages(['email' => 'E-mail ou mot de passe incorrect.']);
        }

        RateLimiter::clear($cle);
        if ($avecCode) {
            if (! DoubleAuthentification::envoyer($utilisateur, $request)) {
                throw ValidationException::withMessages(['email' => "Impossible d'envoyer le code de vérification pour le moment. Réessayez dans quelques instants."]);
            }
            $request->session()->regenerate();
            $request->session()->put('2fa', ['user_id' => $utilisateur->id]);

            return redirect('/verification');
        }
        if ($portail !== User::DEMANDEUR) {
            Cookie::queue('portail', $portail, 60 * 24 * 90);   // retrouver son portail si la session expire
        }
        $request->session()->regenerate();
        SecuriteConnexion::ouvrirSession($request, $request->user());   // une seule session : la précédente est fermée
        Journal::noter('connexion', 'Connexion sur le portail '.$portail.'.', null, $request->user());

        return redirect()->intended('/tableau-de-bord');
    }

    public function showRegister()
    {
        return Inertia::render('Auth/Register');
    }

    /** Use case « S'inscrire » : le demandeur crée lui-même son compte. */
    public function register(Request $request, ReservationService $reservations, PhotoService $photos)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'service' => ['nullable', 'string', 'max:120'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            // Photo obligatoire à l'inscription : elle permet à l'école d'identifier l'emprunteur en cas de problème avec le matériel.
            'photo' => ['required', ...PhotoService::REGLES],
        ], PhotoService::MESSAGES + [
            'photo.required' => 'Ajoutez votre photo pour créer votre compte : elle est obligatoire.',
            'name.required' => 'Saisissez votre nom complet.',
            'email.required' => 'Saisissez votre adresse e-mail.',
            'email.unique' => 'Un compte existe déjà avec cette adresse e-mail.',
            'password.min' => 'Le mot de passe doit contenir au moins 8 caractères.',
            'password.confirmed' => 'Les deux mots de passe ne correspondent pas.',
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'service' => $data['service'] ?? null,
            'password' => Hash::make($data['password']),
            'role' => User::DEMANDEUR,
            'actif' => true,
        ]);

        $photos->enregistrer($user, $request->file('photo'));

        // Mail de bienvenue (un échec d'envoi ne bloque jamais l'inscription).
        Notifier::envoyer(
            $user, 'Bienvenue sur SupAccess ! Parcourez le catalogue et faites votre première réservation.', 'success', '/equipements', true,
            CourrielFactory::bienvenue($user, $reservations->limite(), $reservations->dureeMaxJours())
        );

        Auth::login($user);
        $request->session()->regenerate();
        SecuriteConnexion::ouvrirSession($request, $user, false);

        return redirect('/tableau-de-bord')->with('success', 'Bienvenue sur SupAccess, '.$user->name.' !');
    }

    public function logout(Request $request)
    {
        $portail = User::urlConnexion($request->user()?->role);
        Journal::noter('deconnexion', 'Déconnexion.');
        if ($request->user()) {
            User::whereKey($request->user()->id)->update(['derniere_activite_at' => null]);   // plus de session ouverte
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect($portail);
    }
}
