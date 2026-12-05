<?php

namespace App\Http\Controllers;

use App\Models\Equipement;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Amende;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Adresse encodée dans le QR code de chaque équipement : /scan/<code>.
 *  - gestionnaire : page de remise / retour du matériel ;
 *  - demandeur : fiche de l'équipement ;
 *  - admin : retour au tableau de bord.
 * Un visiteur non connecté est d'abord envoyé se connecter, puis ramené ici.
 */
class ScanController extends Controller
{
    public function show(Request $request, string $code)
    {
        $equipement = Equipement::with('categorie')->where('code', strtoupper(trim($code)))->first();
        abort_if(! $equipement, 404, 'Équipement introuvable.');

        $user = $request->user();
        if ($user->role === User::DEMANDEUR) {
            return redirect('/equipements/'.$equipement->id);
        }
        if ($user->role === User::ADMIN) {
            return redirect('/tableau-de-bord')->with('error', 'Le scan des équipements est réservé aux gestionnaires.');
        }

        $reservations = Reservation::with(['demandeur', 'equipement.categorie', 'equipementPropose'])->where('equipement_id', $equipement->id)
            ->whereIn('statut', [Reservation::ACCEPTEE, Reservation::TERMINEE])->orderBy('date_debut')->get()
            ->map(fn (Reservation $r) => $r->dto() + [
                'demandeur' => $r->demandeur->name, 'email' => $r->demandeur->email, 'service' => $r->demandeur->service, 'photo_url' => $r->demandeur->photo_url,
                'peut_remise' => $r->statut === Reservation::ACCEPTEE && ! $r->remis_at && $r->date_debut->lte(now()->addHours(12)),
                'peut_retour' => $r->statut === Reservation::TERMINEE || ($r->statut === Reservation::ACCEPTEE && (bool) $r->remis_at),
            ])->values();

        return Inertia::render('Equipements/Scan', [
            'equipement' => $equipement->toCard(),
            'reservations' => $reservations,
            'amendes' => ['retard' => Amende::parJourRetard(), 'dommage' => Amende::dommage()],
        ]);
    }
}
