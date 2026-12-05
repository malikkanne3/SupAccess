<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Double authentification des administrateurs : après le bon mot de passe, un code à 6 chiffres est envoyé par e-mail.
 * Le code n'est jamais stocké en clair (empreinte dans la session), expire en 10 minutes, ne sert qu'une fois,
 * et 5 essais ratés annulent la tentative.
 */
final class DoubleAuthentification
{
    public const MINUTES = 10;
    public const MAX_ESSAIS = 5;
    public const DELAI_RENVOI = 60;

    public static function actif(string $role): bool
    {
        return $role === User::ADMIN && (bool) config('supaccess.double_authentification_admin', true);
    }

    private static function empreinte(int $id, string $code): string
    {
        return hash_hmac('sha256', $id.'|'.$code, (string) config('app.key'));
    }

    public static function url(): string
    {
        return Portails::url(User::ADMIN).'/verification';
    }

    public static function demarrer(Request $request, User $u, bool $remember): void
    {
        $code = (string) random_int(100000, 999999);

        $request->session()->put('double_auth', [
            'user_id' => $u->id,
            'hash' => self::empreinte($u->id, $code),
            'expire' => now()->addMinutes(self::MINUTES)->timestamp,
            'essais' => 0,
            'remember' => $remember,
            'envoye' => now()->timestamp,
        ]);

        Notifier::courriel($u, CourrielFactory::codeConnexion($u, $code, self::MINUTES, SecuriteConnexion::appareil((string) $request->userAgent()), (string) $request->ip()));
        Journal::noter('double_authentification', 'Code de connexion envoyé par e-mail.', $u, $u);
    }

    /** @return array<string, mixed>|null */
    public static function etat(Request $request): ?array
    {
        $etat = $request->session()->get('double_auth');

        return is_array($etat) && ($etat['expire'] ?? 0) >= now()->timestamp ? $etat : null;
    }

    public static function utilisateur(Request $request): ?User
    {
        $etat = self::etat($request);
        $u = $etat ? User::find($etat['user_id']) : null;

        return $u && $u->actif ? $u : null;
    }

    public static function secondesAvantRenvoi(Request $request): int
    {
        $etat = self::etat($request);

        return $etat ? max(0, self::DELAI_RENVOI - (now()->timestamp - (int) $etat['envoye'])) : 0;
    }

    /** Vérifie le code saisi. Renvoie l'administrateur ; sinon lève une erreur de validation sur le champ « code ». */
    public static function verifier(Request $request, string $saisi): User
    {
        $u = self::utilisateur($request);
        if (! $u) {
            $request->session()->forget('double_auth');
            throw ValidationException::withMessages(['code' => 'Ce code a expiré. Reconnectez-vous pour en recevoir un nouveau.']);
        }

        $etat = self::etat($request);
        $saisi = preg_replace('/\D/', '', $saisi) ?? '';

        if (! hash_equals($etat['hash'], self::empreinte($u->id, $saisi))) {
            $etat['essais'] = (int) $etat['essais'] + 1;
            Journal::noter('connexion_echec', 'Code de double authentification incorrect.', null, $u);

            if ($etat['essais'] >= self::MAX_ESSAIS) {
                $request->session()->forget('double_auth');
                throw ValidationException::withMessages(['code' => 'Trop d\'essais incorrects : reconnectez-vous pour recevoir un nouveau code.']);
            }
            $request->session()->put('double_auth', $etat);
            $reste = self::MAX_ESSAIS - $etat['essais'];
            throw ValidationException::withMessages(['code' => "Code incorrect. Il vous reste {$reste} essai(s)."]);
        }

        return $u;
    }
}
