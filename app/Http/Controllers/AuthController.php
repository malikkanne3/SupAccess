<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\CourrielFactory;
use App\Services\Notifier;
use App\Services\ReservationService;
use App\Services\PhotoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
        return Inertia::render('Auth/Login', ['portail' => $this->portail($request)]);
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
        if ($utilisateur && ! $utilisateur->actif && Hash::check($data['password'], $utilisateur->password)) {
            throw ValidationException::withMessages(['email' => 'Ce compte est désactivé. Contactez la direction.']);
        }

        if (! Auth::attempt(['email' => $data['email'], 'password' => $data['password'], 'role' => $portail, 'actif' => true], $request->boolean('remember'))) {
            RateLimiter::hit($cle, 60);
            throw ValidationException::withMessages(['email' => 'E-mail ou mot de passe incorrect.']);
        }

        RateLimiter::clear($cle);
        $request->session()->regenerate();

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
            // Photo facultative à l'inscription : elle permet à l'école d'identifier l'emprunteur en cas de problème avec le matériel.
            'photo' => ['nullable', ...PhotoService::REGLES],
        ], PhotoService::MESSAGES + [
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

        if ($request->hasFile('photo')) {
            $photos->enregistrer($user, $request->file('photo'));
        }

        // Mail de bienvenue (un échec d'envoi ne bloque jamais l'inscription).
        Notifier::envoyer(
            $user, 'Bienvenue sur SupAccess ! Parcourez le catalogue et faites votre première réservation.', 'success', '/equipements', true,
            CourrielFactory::bienvenue($user, $reservations->limite(), $reservations->dureeMaxJours())
        );

        Auth::login($user);
        $request->session()->regenerate();

        return redirect('/tableau-de-bord')->with('success', 'Bienvenue sur SupAccess, '.$user->name.' !');
    }

    public function logout(Request $request)
    {
        $portail = User::urlConnexion($request->user()?->role);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect($portail);
    }
}
