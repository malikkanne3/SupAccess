<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Double authentification de l'administrateur : après l'e-mail et le mot de passe, un code à 6 chiffres
 * est envoyé par e-mail. Il est stocké haché, valable 10 minutes, utilisable une seule fois, 5 essais maximum.
 * Désactivable avec ADMIN_2FA=false dans le fichier .env.
 */
final class DoubleAuthentification
{
    public const DUREE_MINUTES = 10;
    public const MAX_ESSAIS = 5;
    public const DELAI_RENVOI_SECONDES = 60;

    public static function active(): bool
    {
        return (bool) config('supaccess.double_auth_admin', true);
    }

    /** Génère et envoie un nouveau code. Renvoie false si l'e-mail n'a pas pu partir (le code est alors annulé). */
    public static function envoyer(User $u, Request $request): bool
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        User::whereKey($u->id)->update([
            'code_2fa' => self::empreinte($u, $code),
            'code_2fa_expire_at' => now()->addMinutes(self::DUREE_MINUTES),
            'code_2fa_envoye_at' => now(),
            'code_2fa_essais' => 0,
        ]);

        $envoye = Notifier::courriel($u, CourrielFactory::codeVerification(
            $u, $code, self::DUREE_MINUTES, (string) $request->ip(), SecuriteConnexion::appareil((string) $request->userAgent())
        ));
        if (! $envoye) {
            self::effacer($u);

            return false;
        }
        Journal::noter('code_2fa_envoye', 'Code de vérification envoyé par e-mail à l\'administrateur.', $u, $u);

        return true;
    }

    /** @return 'ok'|'incorrect'|'expire'|'trop_essais' */
    public static function verifier(User $u, string $code): string
    {
        $u = $u->fresh();
        if (! $u->code_2fa || ! $u->code_2fa_expire_at || $u->code_2fa_expire_at->isPast()) {
            self::effacer($u);

            return 'expire';
        }
        if (hash_equals($u->code_2fa, self::empreinte($u, $code))) {
            self::effacer($u);

            return 'ok';
        }

        $essais = (int) $u->code_2fa_essais + 1;
        if ($essais >= self::MAX_ESSAIS) {
            self::effacer($u);
            Journal::noter('code_2fa_echec', 'Code de vérification erroné saisi '.self::MAX_ESSAIS.' fois : code annulé.', $u, $u);

            return 'trop_essais';
        }
        User::whereKey($u->id)->update(['code_2fa_essais' => $essais]);
        Journal::noter('code_2fa_echec', 'Code de vérification incorrect saisi.', $u, $u);

        return 'incorrect';
    }

    public static function essaisRestants(User $u): int
    {
        return max(0, self::MAX_ESSAIS - (int) $u->fresh()->code_2fa_essais);
    }

    public static function secondesAvantRenvoi(User $u): int
    {
        $envoye = $u->fresh()->code_2fa_envoye_at;

        return $envoye ? max(0, self::DELAI_RENVOI_SECONDES - (now()->timestamp - $envoye->timestamp)) : 0;
    }

    public static function effacer(User $u): void
    {
        User::whereKey($u->id)->update(['code_2fa' => null, 'code_2fa_expire_at' => null, 'code_2fa_essais' => 0]);
    }

    /** j***@supdeco.sn : on n'affiche pas l'adresse complète sur la page du code. */
    public static function masquer(string $email): string
    {
        [$nom, $domaine] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($nom, 0, 1).'***@'.$domaine;
    }

    private static function empreinte(User $u, string $code): string
    {
        return hash_hmac('sha256', $u->id.'|'.$code, (string) config('app.key'));
    }
}
