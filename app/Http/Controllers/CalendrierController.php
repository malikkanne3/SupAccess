<?php

namespace App\Http\Controllers;

use App\Models\Equipement;
use App\Models\Reservation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Deux calendriers distincts :
 *  - le demandeur a un calendrier PERSONNEL : uniquement ses réservations acceptées ou refusées ;
 *  - le gestionnaire a le calendrier GLOBAL : toutes les réservations, tous statuts.
 */
class CalendrierController extends Controller
{
    public function index()
    {
        $gestion = auth()->user()->role === User::GESTIONNAIRE;

        return Inertia::render('Calendrier/Index', [
            // Les capacités (stock) ne sont envoyées qu'au gestionnaire.
            'equipements' => $gestion
                ? Equipement::withSum('pannesActives as panne_qty', 'quantite')->orderBy('nom')->get()
                    ->map(fn ($e) => ['id' => $e->id, 'nom' => $e->nom, 'capacite' => max(0, $e->quantite_totale - $e->quantiteEnPanne()), 'total' => $e->quantite_totale])
                : [],
            'global' => $gestion,
        ]);
    }

    /** JSON : réservations qui chevauchent [start, end), avec leurs détails complets pour la fenêtre du calendrier. */
    public function evenements(Request $request)
    {
        $request->validate(['start' => ['required', 'date'], 'end' => ['required', 'date']]);
        $debut = Carbon::parse($request->start)->startOfDay();
        $fin = Carbon::parse($request->end)->startOfDay();
        $user = $request->user();
        $gestion = $user->role === User::GESTIONNAIRE;

        $requete = Reservation::with(['equipement.categorie', 'equipementPropose', 'demandeur', 'gestionnaire'])
            ->where('date_debut', '<', $fin)->where('date_fin', '>', $debut)
            ->when($request->filled('equipement_id'), fn ($q) => $q->where('equipement_id', $request->equipement_id));

        if ($gestion) {
            // Calendrier global : tout, y compris les demandes en attente, refusées ou annulées.
            $requete->whereIn('statut', [
                Reservation::EN_ATTENTE, Reservation::ACCEPTEE, Reservation::TERMINEE, Reservation::RENDUE,
                Reservation::ALTERNATIVE, Reservation::REFUSEE, Reservation::ANNULEE,
            ]);
        } else {
            // Calendrier personnel : mes réservations acceptées (y compris terminées / rendues) ou refusées.
            $requete->where('user_id', $user->id)
                ->whereIn('statut', [Reservation::ACCEPTEE, Reservation::TERMINEE, Reservation::RENDUE, Reservation::REFUSEE]);
        }

        $evenements = $requete->orderBy('date_debut')->get()->map(function (Reservation $r) use ($gestion) {
            $details = [
                'equipement' => $r->equipement->nom,
                'photo' => $r->equipement->vignette_url,
                'categorie' => $r->equipement->categorie?->nom,
                'quantite' => $r->quantite,
                'statut' => $r->statut,
                'debut' => $r->date_debut->format('Y-m-d H:i:s'),
                'fin' => $r->date_fin->format('Y-m-d H:i:s'),
                'motif' => $r->motif,
                'motif_refus' => $r->motif_refus,
                'demande_le' => $r->created_at?->format('Y-m-d H:i:s'),
                'traitee_par' => $r->gestionnaire?->name,
                'rendu_le' => $r->rendu_at?->format('Y-m-d H:i:s'),
                'alternative' => $r->equipementPropose?->nom,
            ];
            if ($gestion) {
                $details['demandeur'] = ['nom' => $r->demandeur->name, 'email' => $r->demandeur->email, 'service' => $r->demandeur->service];
            }

            return [
                'id' => $r->id,
                'titre' => $r->equipement->nom,
                'vignette' => $r->equipement->vignette_url,
                'equipement_id' => $r->equipement_id,
                'quantite' => $r->quantite,
                'statut' => $r->statut,
                'debut' => $details['debut'],
                'fin' => $details['fin'],
                'par' => $gestion ? $r->demandeur->name : null,
                'details' => $details,
            ];
        });

        return response()->json($evenements);
    }
}
