<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attente;
use App\Models\Prolongation;
use App\Models\Reservation;
use App\Models\User;
use App\Services\CourrielFactory;
use App\Services\Journal;
use App\Services\ListeAttenteService;
use App\Services\Notifier;
use App\Services\PhotoService;
use App\Services\SecuriteConnexion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class UtilisateurController extends Controller
{
    public function index(Request $request)
    {
        $admin = $request->user();
        $users = User::withCount(['reservations', 'reservations as non_rendus' => fn ($q) => $q->where('statut', Reservation::TERMINEE)])
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->whereLike('name', '%'.$request->q.'%')
                ->orWhereLike('email', '%'.$request->q.'%')->orWhereLike('service', '%'.$request->q.'%')))
            ->when($request->filled('role'), fn ($q) => $q->where('role', $request->role))
            ->when($request->statut === 'actif', fn ($q) => $q->where('actif', true))
            ->when($request->statut === 'inactif', fn ($q) => $q->where('actif', false))
            ->when($request->statut === 'retard', fn ($q) => $q->whereHas('reservations', fn ($r) => $r->where('statut', Reservation::TERMINEE)))
            ->when($request->statut === 'sans_photo', fn ($q) => $q->whereNull('photo'))
            ->orderBy('role')->orderBy('name')
            ->paginate(12)->withQueryString()
            ->through(fn ($u) => [
                'peut_supprimer' => $u->peutEtreSupprimePar($admin),
                'bloque' => (bool) $u->bloque_at,
                'moi' => $u->id === $admin->id,
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role,
                'service' => $u->service, 'actif' => $u->actif, 'reservations' => $u->reservations_count,
                'non_rendus' => $u->non_rendus, 'photo_url' => $u->photo_url,
                'created_at' => $u->created_at->format('Y-m-d H:i:s'),
            ]);

        return Inertia::render('Admin/Utilisateurs', [
            'users' => $users,
            'filtres' => $request->only('q', 'role', 'statut'),
            'resume' => [
                'total' => User::count(),
                'actifs' => User::where('actif', true)->count(),
                'inactifs' => User::where('actif', false)->count(),
                'en_retard' => User::whereHas('reservations', fn ($r) => $r->where('statut', Reservation::TERMINEE))->count(),
                'sans_photo' => User::whereNull('photo')->count(),
            ],
        ]);
    }

    /** Use case « Créer les comptes admin et gestionnaire ». */
    public function store(Request $request, PhotoService $photos)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'role' => ['required', Rule::in([User::GESTIONNAIRE, User::ADMIN])],
            'service' => ['nullable', 'string', 'max:120'],
            'password' => ['required', 'string', 'min:8'],
            'photo' => ['required', ...PhotoService::REGLES],   // photo obligatoire à la création du compte
        ], PhotoService::MESSAGES + [
            'photo.required' => 'Ajoutez la photo de la personne : elle est obligatoire pour créer le compte.',
            'email.unique' => 'Un compte existe déjà avec cette adresse e-mail.',
            'password.min' => 'Le mot de passe provisoire doit contenir au moins 8 caractères.',
        ]);

        $nouveau = User::create(array_merge(collect($data)->except('photo')->all(), ['actif' => true, 'created_by' => $request->user()->id, 'password' => Hash::make($data['password'])]));
        $photos->enregistrer($nouveau, $request->file('photo'));
        Journal::noter('compte_cree', "Compte {$nouveau->role} créé : {$nouveau->name} ({$nouveau->email}).", $nouveau);

        return back()->with('success', 'Compte créé. Communiquez le mot de passe provisoire à la personne concernée.');
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(User::ROLES)],
            'actif' => ['required', 'boolean'],
        ]);

        if ($user->id === $request->user()->id && ($data['role'] !== User::ADMIN || ! $data['actif'])) {
            return back()->with('error', 'Vous ne pouvez pas retirer vos propres droits ni désactiver votre compte.');
        }

        $etaitActif = (bool) $user->actif;
        $ancienRole = $user->role;
        $user->update($data);
        $admin = $request->user();
        $message = 'Utilisateur mis à jour.';

        if ($ancienRole !== $user->role) {
            Journal::noter('role_modifie', "Rôle de {$user->name} modifié : {$ancienRole} -> {$user->role}.", $user);
        }
        if ($etaitActif && ! $user->actif) {
            Journal::noter('compte_desactive', "Compte désactivé : {$user->name} ({$user->email}).", $user);
            $envoye = Notifier::courriel($user, CourrielFactory::compteDesactiveAdmin($user, $admin));
            $message = $envoye ? 'Compte désactivé. La personne en a été informée par e-mail.' : "Compte désactivé. L'e-mail d'information n'a pas pu être envoyé : prévenez la personne directement.";
        } elseif (! $etaitActif && $user->actif) {
            Journal::noter('compte_reactive', "Compte réactivé : {$user->name} ({$user->email}).", $user);
            Notifier::courriel($user, CourrielFactory::compteReactive($user, $admin));
            $message = 'Compte réactivé. La personne en a été informée par e-mail.';
        }

        return back()->with('success', $message);
    }

    /** Déblocage manuel (compte bloqué après 5 échecs de connexion), sans attendre la réinitialisation du mot de passe. */
    public function debloquer(Request $request, User $user)
    {
        SecuriteConnexion::debloquer($user);
        Journal::noter('compte_debloque', "Compte débloqué par l'administration : {$user->name} ({$user->email}).", $user);

        return back()->with('success', "Compte de {$user->name} débloqué.");
    }

    /**
     * Réinitialisation du mot de passe d'un compte par l'administration :
     *  - « lien »       : un e-mail permet à la personne de choisir elle-même son nouveau mot de passe (le plus sûr) ;
     *  - « provisoire » : l'admin définit un mot de passe qu'il communique directement (il ne part jamais par e-mail).
     * Dans les deux cas : sessions ouvertes fermées, compte débloqué, action inscrite au journal.
     * Un autre admin n'est concerné que si l'on est son créateur (même règle que la suppression).
     */
    public function reinitialiserMotDePasse(Request $request, User $user)
    {
        $admin = $request->user();

        if ($user->id === $admin->id) {
            return back()->with('error', 'Pour changer votre propre mot de passe, utilisez votre profil.');
        }
        if ($user->role === User::ADMIN && (int) $user->created_by !== $admin->id) {
            return back()->with('error', "Vous ne pouvez réinitialiser le mot de passe d'un autre administrateur que si vous avez créé son compte. Il peut utiliser « Mot de passe oublié » sur son portail.");
        }
        if (! $user->actif) {
            return back()->with('error', "Ce compte est désactivé : réactivez-le avant de réinitialiser son mot de passe.");
        }

        $data = $request->validate([
            'mode' => ['required', Rule::in(['lien', 'provisoire'])],
            'password' => ['nullable', 'required_if:mode,provisoire', 'string', 'min:8'],
        ], [
            'password.required_if' => 'Saisissez le mot de passe provisoire (ou utilisez « Générer »).',
            'password.min' => 'Le mot de passe provisoire doit contenir au moins 8 caractères.',
        ]);

        if ($data['mode'] === 'lien') {
            $jeton = Password::broker()->createToken($user);
            $lien = url('/reinitialiser-mot-de-passe/'.$jeton).'?email='.urlencode($user->email);
            $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);
            $envoye = Notifier::courriel($user, CourrielFactory::motDePasseReinitialiseParAdmin($user, $admin, $lien, $minutes));

            User::whereKey($user->id)->update(['session_token' => Str::random(40)]);   // ferme les sessions ouvertes
            Journal::noter('mdp_reinitialise_admin', "Lien de réinitialisation envoyé à {$user->name} ({$user->email}) par {$admin->name}.", $user);

            return $envoye
                ? back()->with('success', "Un e-mail avec un lien de réinitialisation a été envoyé à {$user->name}.")
                : back()->with('error', "L'e-mail n'a pas pu être envoyé à {$user->name}. Utilisez plutôt un mot de passe provisoire.");
        }

        $user->forceFill(['password' => Hash::make($data['password'])]);
        $user->setRememberToken(Str::random(60));
        $user->save();
        SecuriteConnexion::debloquer($user);
        User::whereKey($user->id)->update(['session_token' => Str::random(40)]);   // ferme les sessions ouvertes
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();

        Journal::noter('mdp_reinitialise_admin', "Mot de passe provisoire défini pour {$user->name} ({$user->email}) par {$admin->name}.", $user);
        Notifier::courriel($user, CourrielFactory::motDePasseReinitialiseParAdmin($user, $admin, null, 0));

        return back()->with('success', "Mot de passe provisoire enregistré pour {$user->name}. Communiquez-le-lui directement : il ne s'affichera plus.");
    }

    /**
     * Supprimer un compte : gestionnaires et demandeurs librement ; un admin uniquement s'il l'a créé lui-même.
     * L'historique des réservations est conservé, les données personnelles sont effacées.
     */
    public function destroy(Request $request, User $user, PhotoService $photos, ListeAttenteService $attentes)
    {
        $admin = $request->user();

        if ($user->id === $admin->id) {
            return back()->with('error', 'Vous ne pouvez pas supprimer votre propre compte.');
        }
        if (! $user->peutEtreSupprimePar($admin)) {
            return back()->with('error', "Vous ne pouvez supprimer un compte administrateur que si vous l'avez créé vous-même.");
        }

        $enMain = $user->reservations()->where(fn ($q) => $q->where('statut', Reservation::TERMINEE)
            ->orWhere(fn ($w) => $w->where('statut', Reservation::ACCEPTEE)->where('date_debut', '<=', now())))->exists();
        if ($enMain) {
            return back()->with('error', "Ce compte a du matériel en cours d'emprunt ou non rendu : supprimez-le après le retour, ou désactivez-le d'ici là.");
        }

        $nom = $user->name;
        $email = $user->email;
        $role = $user->role;

        DB::transaction(function () use ($user, $photos) {
            // Demandes en attente et réservations à venir : annulées, pour libérer le stock.
            $user->reservations()->whereIn('statut', [Reservation::EN_ATTENTE, Reservation::ALTERNATIVE, Reservation::ACCEPTEE])
                ->update(['statut' => Reservation::ANNULEE]);
            Attente::where('user_id', $user->id)->delete();
            Prolongation::where('user_id', $user->id)->where('statut', Prolongation::EN_ATTENTE)->update(['statut' => Prolongation::ANNULEE]);
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();

            $photos->supprimer($user);
            // L'adresse e-mail est libérée (elle pourra être réutilisée) ; le nom reste dans l'historique.
            $user->forceFill([
                'email' => 'supprime-'.$user->id.'-'.now()->timestamp.'@supaccess.invalid',
                'name' => $user->name.' (supprimé)',
                'actif' => false,
                'password' => Hash::make(Str::random(40)),
            ])->save();
            $user->delete();
        });

        Journal::noter('compte_supprime', "Compte supprimé : {$nom} ({$email}), profil {$role}.", null, $admin);
        $attentes->verifier();   // le stock libéré peut servir à la liste d'attente

        return back()->with('success', "Compte de {$nom} supprimé.");
    }
}
