<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use App\Models\Prolongation;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        return Inertia::render('Notifications/Index', [
            'notifications' => $request->user()->notifications()->take(100)->get()->map(fn ($n) => [
                'id' => $n->id,
                'type' => $n->type,
                'message' => $n->message,
                'lien' => $n->lien,
                'lu' => (bool) $n->lu_at,
                'date' => $n->created_at->format('Y-m-d H:i:s'),
            ]),
        ]);
    }

    /**
     * Sondage léger (toutes les ~8 s depuis l'interface) : compteurs et nouvelles notifications depuis l'identifiant `apres`.
     * C'est ce qui fait apparaître cloche, badges et messages sans recharger la page.
     */
    public function live(Request $request)
    {
        $user = $request->user();
        $apres = $request->has('apres') ? max(0, (int) $request->query('apres')) : null;
        $dernier = (int) $user->notifications()->max('id');

        $nouvelles = $apres !== null
            ? $user->notifications()->where('id', '>', $apres)->orderBy('id')->take(5)->get()->map(fn ($n) => [
                'id' => $n->id, 'type' => $n->type, 'message' => $n->message, 'lien' => $n->lien,
            ])->values()
            : [];

        return response()->json([
            'non_lues' => $user->notifications()->whereNull('lu_at')->count(),
            'en_attente' => $user->role === User::GESTIONNAIRE ? Reservation::where('statut', Reservation::EN_ATTENTE)->count() : 0,
            'prolongations' => $user->role === User::GESTIONNAIRE ? Prolongation::where('statut', Prolongation::EN_ATTENTE)->count() : 0,
            'dernier_id' => $dernier,
            'nouvelles' => $nouvelles,
        ]);
    }

    public function lire(Request $request, Notification $notification)
    {
        abort_unless($notification->user_id === $request->user()->id, 403);
        $notification->update(['lu_at' => $notification->lu_at ?? now()]);

        return $notification->lien ? redirect($notification->lien) : back();
    }

    public function toutLire(Request $request)
    {
        $request->user()->notifications()->whereNull('lu_at')->update(['lu_at' => now()]);

        return back()->with('success', 'Toutes les notifications sont marquées comme lues.');
    }
}
