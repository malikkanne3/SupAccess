<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Sécurité des connexions :
 *  - 5 échecs de connexion sur un compte existant = compte bloqué, débloqué par la réinitialisation du mot de passe (mail envoyé) ;
 *  - une seule session active par compte : une nouvelle connexion ferme la précédente et prévient la personne par mail.
 */
final class SecuriteConnexion
{
    public const MAX_TENTATIVES = 5;

    /**
     * L'administrateur n'est concerné que lorsqu'il existe au moins deux comptes admin actifs :
     * avec un seul admin, un blocage couperait toute l'administration (il reste protégé par la limite de 5 essais par minute).
     */
    public static function verrouillable(User $u): bool
    {
        return $u->role !== User::ADMIN || User::where('role', User::ADMIN)->where('actif', true)->count() >= 2;
    }

    /** Compte un échec de connexion. Renvoie true si le compte vient d'être bloqué. */
    public static function echec(User $u): bool
    {
        if (! $u->actif || $u->bloque_at || ! self::verrouillable($u)) {
            return false;
        }

        $n = (int) $u->tentatives_echouees + 1;
        if ($n < self::MAX_TENTATIVES) {
            User::whereKey($u->id)->update(['tentatives_echouees' => $n]);

            return false;
        }

        self::bloquer($u);

        return true;
    }

    public static function bloquer(User $u): void
    {
        User::whereKey($u->id)->update(['bloque_at' => now(), 'tentatives_echouees' => self::MAX_TENTATIVES]);
        $u->refresh();

        $jeton = Password::broker()->createToken($u);
        $lien = url('/reinitialiser-mot-de-passe/'.$jeton).'?email='.urlencode($u->email);
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        Journal::noter('compte_bloque', "Compte bloqué après ".self::MAX_TENTATIVES." échecs de connexion : {$u->name} ({$u->email}).", $u, $u);
        Notifier::courriel($u, CourrielFactory::compteBloque($u, $lien, $minutes));
    }

    public static function debloquer(User $u): void
    {
        User::whereKey($u->id)->update(['bloque_at' => null, 'tentatives_echouees' => 0]);
    }

    /** Ouvre la session unique du compte ; si une autre session était active, elle est fermée et la personne est prévenue. */
    public static function ouvrirSession(Request $request, User $u, bool $prevenir = true): void
    {
        $precedenteActive = $u->session_token && $u->derniere_activite_at
            && $u->derniere_activite_at->gt(now()->subMinutes((int) config('session.lifetime', 120)));

        $jeton = Str::random(40);
        $request->session()->put('session_unique', $jeton);
        User::whereKey($u->id)->update(['session_token' => $jeton, 'derniere_activite_at' => now(), 'tentatives_echouees' => 0]);

        if ($precedenteActive && $prevenir) {
            Journal::noter('session_remplacee', 'Connexion depuis un nouvel appareil : la session précédente a été fermée.', $u, $u);
            Notifier::courriel($u, CourrielFactory::nouvelleConnexion($u, (string) $request->ip(), self::appareil((string) $request->userAgent())));
        }
    }

    public static function appareil(string $ua): string
    {
        $navigateur = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'Navigateur inconnu',
        };
        $systeme = match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'système inconnu',
        };

        return "{$navigateur} sur {$systeme}";
    }
}
