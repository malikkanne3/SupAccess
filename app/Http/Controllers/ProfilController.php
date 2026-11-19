<?php

namespace App\Http\Controllers;

use App\Models\Reservation;
use App\Models\User;
use App\Services\PhotoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

class ProfilController extends Controller
{
    public function edit(Request $request)
    {
        $user = $request->user();

        return Inertia::render('Profil/Edit', [
            'profil' => [
                'name' => $user->name, 'email' => $user->email, 'service' => $user->service, 'role' => $user->role,
                'photo_url' => $user->photo_url, 'depuis' => $user->created_at->format('Y-m-d H:i:s'),
            ],
            'stats' => $this->stats($user),
        ]);
    }

    /** Chiffres affichés sur le profil : propres à chaque rôle. */
    private function stats(User $user): array
    {
        return match ($user->role) {
            User::GESTIONNAIRE => [
                'traitees' => $user->reservationsTraitees()->count(),
                'en_attente' => Reservation::where('statut', Reservation::EN_ATTENTE)->count(),
                'retours' => Reservation::where('statut', Reservation::TERMINEE)->count(),
            ],
            User::ADMIN => [
                'comptes' => User::count(),
                'actifs' => User::where('actif', true)->count(),
                'inactifs' => User::where('actif', false)->count(),
            ],
            default => [
                'total' => $user->reservations()->count(),
                'rendues' => $user->reservations()->where('statut', Reservation::RENDUE)->count(),
                'actives' => $user->reservationsActives()->count(),
            ],
        };
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'service' => ['nullable', 'string', 'max:120'],
        ], ['name.required' => 'Votre nom ne peut pas être vide.']);

        $request->user()->update($data);

        return back()->with('success', 'Profil mis à jour.');
    }

    /** Ajoute ou remplace la photo de profil (tous les rôles). */
    public function photo(Request $request, PhotoService $photos)
    {
        $request->validate(['photo' => ['required', ...PhotoService::REGLES]], PhotoService::MESSAGES + ['photo.required' => 'Choisissez une photo.']);

        $photos->enregistrer($request->user(), $request->file('photo'));

        return back()->with('success', 'Photo de profil enregistrée.');
    }

    public function supprimerPhoto(Request $request, PhotoService $photos)
    {
        $photos->supprimer($request->user());

        return back()->with('success', 'Photo de profil supprimée.');
    }

    public function motDePasse(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'current_password.required' => 'Saisissez votre mot de passe actuel.',
            'current_password.current_password' => 'Le mot de passe actuel est incorrect.',
            'password.min' => 'Le nouveau mot de passe doit contenir au moins 8 caractères.',
            'password.confirmed' => 'Les deux mots de passe ne correspondent pas.',
        ]);

        $request->user()->update(['password' => Hash::make($data['password'])]);

        return back()->with('success', 'Mot de passe modifié.');
    }
}
