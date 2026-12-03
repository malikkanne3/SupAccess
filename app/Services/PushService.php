<?php

namespace App\Services;

use App\Models\AbonnementPush;
use App\Models\User;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use ReflectionClass;
use Throwable;

/**
 * Notifications push (navigateur / téléphone), envoyées en plus de la cloche et de l'e-mail.
 * Sans clés VAPID dans le .env (php artisan push:cles), le service est inactif et rien ne change.
 * Un échec d'envoi ne bloque jamais l'action métier.
 */
final class PushService
{
    /** Services de notification des navigateurs : seules leurs adresses sont acceptées comme abonnement. */
    public const HOTES_AUTORISES = ['googleapis.com', 'push.services.mozilla.com', 'push.apple.com', 'notify.windows.com'];

    public static function actif(): bool
    {
        return filled(config('supaccess.push.public')) && filled(config('supaccess.push.private')) && class_exists(WebPush::class);
    }

    public static function clePublique(): ?string
    {
        return self::actif() ? (string) config('supaccess.push.public') : null;
    }

    /** L'adresse d'abonnement appartient-elle à un service push connu ? (évite d'envoyer des requêtes vers n'importe quelle adresse) */
    public static function endpointAutorise(string $endpoint): bool
    {
        $p = parse_url($endpoint);
        if (($p['scheme'] ?? '') !== 'https' || empty($p['host'])) {
            return false;
        }
        $hote = strtolower($p['host']);
        foreach (self::HOTES_AUTORISES as $autorise) {
            if ($hote === $autorise || str_ends_with($hote, '.'.$autorise)) {
                return true;
            }
        }

        return false;
    }

    /** Programme l'envoi APRÈS la réponse HTTP : l'utilisateur n'attend jamais le service de notifications. */
    public static function notifier(User $user, string $message, string $type = 'info', ?string $lien = null): void
    {
        if (! self::actif()) {
            return;
        }
        $titre = in_array($type, ['warning', 'danger', 'error'], true) ? 'SupAccess — à vérifier' : 'SupAccess';
        app()->terminating(fn () => self::envoyer($user, $titre, $message, $lien));
    }

    /** Envoie une notification à tous les appareils de l'utilisateur. Renvoie le nombre d'appareils atteints. */
    public static function envoyer(User $user, string $titre, string $message, ?string $lien = null): int
    {
        if (! self::actif()) {
            return 0;
        }
        $abonnements = AbonnementPush::where('user_id', $user->id)->get();
        if ($abonnements->isEmpty()) {
            return 0;
        }

        try {
            $envoi = self::creer();
            $contenu = json_encode(['title' => $titre, 'body' => Str::limit($message, 180), 'url' => $lien ?: '/notifications'], JSON_UNESCAPED_UNICODE);
            foreach ($abonnements as $a) {
                $envoi->queueNotification(
                    Subscription::create(['endpoint' => $a->endpoint, 'keys' => ['p256dh' => $a->p256dh, 'auth' => $a->auth]]),
                    $contenu,
                    ['TTL' => 86400]
                );
            }

            $reussis = 0;
            foreach ($envoi->flush() as $rapport) {
                if ($rapport->isSuccess()) {
                    $reussis++;
                } elseif ($rapport->isSubscriptionExpired()) {
                    AbonnementPush::where('endpoint_hash', AbonnementPush::empreinte($rapport->getEndpoint()))->delete();   // appareil désabonné
                } else {
                    Log::warning('SupAccess : push refusé pour un appareil de l\'utilisateur '.$user->id.' — '.$rapport->getReason());
                }
            }

            return $reussis;
        } catch (Throwable $e) {
            Log::warning('SupAccess : notification push non envoyée à l\'utilisateur '.$user->id.' — '.$e->getMessage());

            return 0;
        }
    }

    /** Instance WebPush avec délais d'attente courts (les versions 9 et 10 de la bibliothèque n'ont pas le même constructeur). */
    private static function creer(): WebPush
    {
        $auth = ['VAPID' => [
            'subject' => (string) config('supaccess.push.sujet'),
            'publicKey' => (string) config('supaccess.push.public'),
            'privateKey' => (string) config('supaccess.push.private'),
        ]];
        $parametre = (new ReflectionClass(WebPush::class))->getConstructor()?->getParameters()[2] ?? null;

        return $parametre && $parametre->getName() === 'client'
            ? new WebPush($auth, [], new GuzzleClient(['timeout' => 5, 'connect_timeout' => 3]))
            : new WebPush($auth, [], 5);
    }
}
