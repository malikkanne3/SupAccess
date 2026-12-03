<?php

namespace App\Services;

use App\Mail\SupAccessMail;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Notification en base (cloche) + e-mail. Un échec d'envoi ne bloque jamais l'action métier.
 * Les mails détaillés viennent de CourrielFactory ; sans contenu fourni, un mail générique à la même charte est envoyé.
 */
class Notifier
{
    /** Cloche + e-mail. $courriel : contenu détaillé (CourrielFactory) ; sinon mail générique avec le texte du message. */
    public static function envoyer(User $user, string $message, string $type = 'info', ?string $lien = null, bool $mail = true, ?array $courriel = null): void
    {
        Notification::create([
            'user_id' => $user->id,
            'type' => $type,
            'message' => $message,
            'lien' => $lien,
        ]);

        PushService::notifier($user, $message, $type, $lien);   // notification push (si activée), après la réponse

        if ($mail) {
            self::courriel($user, $courriel ?? CourrielFactory::generique($message, $type, $lien));
        }
    }

    /** E-mail seul, sans notification dans l'application (ex. alertes de l'administration, qui n'a pas de cloche). */
    public static function courriel(User $user, array $contenu): bool
    {
        if (! $user->email) {
            return false;
        }

        try {
            Mail::to($user->email)->send(new SupAccessMail($user->name, $user->role, $contenu));

            return true;
        } catch (Throwable $e) {
            Log::warning('SupAccess : e-mail non envoyé à '.$user->email.' — '.$e->getMessage());

            return false;
        }
    }

    public static function gestionnaires(string $message, string $type = 'info', ?string $lien = null, bool $mail = true, ?array $courriel = null): void
    {
        User::where('role', User::GESTIONNAIRE)->where('actif', true)->get()
            ->each(fn (User $g) => self::envoyer($g, $message, $type, $lien, $mail, $courriel));
    }

    /** Tous les administrateurs actifs, par e-mail uniquement. Renvoie le nombre de mails réellement partis. */
    public static function admins(array $courriel): int
    {
        return User::where('role', User::ADMIN)->where('actif', true)->get()
            ->filter(fn (User $a) => self::courriel($a, $courriel))->count();
    }
}
