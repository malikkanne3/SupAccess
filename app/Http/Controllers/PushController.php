<?php

namespace App\Http\Controllers;

use App\Models\AbonnementPush;
use App\Services\PushService;
use App\Services\SecuriteConnexion;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Abonnement des appareils aux notifications push (appelé par le navigateur, pas par un formulaire). */
class PushController extends Controller
{
    /** Clé publique VAPID (null si les notifications push ne sont pas configurées sur le serveur). */
    public function cle()
    {
        return response()->json(['cle' => PushService::clePublique()]);
    }

    public function abonner(Request $request)
    {
        $d = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);
        if (! PushService::endpointAutorise($d['endpoint'])) {
            throw ValidationException::withMessages(['endpoint' => 'Adresse de notification non reconnue.']);
        }

        // Même appareil = même adresse : si un autre compte s'y connecte, l'abonnement lui est transféré.
        AbonnementPush::updateOrCreate(
            ['endpoint_hash' => AbonnementPush::empreinte($d['endpoint'])],
            [
                'user_id' => $request->user()->id, 'endpoint' => $d['endpoint'],
                'p256dh' => $d['keys']['p256dh'], 'auth' => $d['keys']['auth'],
                'appareil' => SecuriteConnexion::appareil((string) $request->userAgent()),
            ]
        );

        return response()->json(['ok' => true]);
    }

    public function desabonner(Request $request)
    {
        $d = $request->validate(['endpoint' => ['required', 'string', 'max:2000']]);
        AbonnementPush::where('user_id', $request->user()->id)->where('endpoint_hash', AbonnementPush::empreinte($d['endpoint']))->delete();

        return response()->json(['ok' => true]);
    }

    /** Envoie une notification de test aux appareils de l'utilisateur connecté. */
    public function test(Request $request)
    {
        $n = PushService::envoyer($request->user(), 'SupAccess', 'Notification de test : tout fonctionne !', '/profil');

        return response()->json(['envoyes' => $n]);
    }
}
