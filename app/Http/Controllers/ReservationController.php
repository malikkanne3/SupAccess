<?php

namespace App\Http\Controllers;

use App\Models\Attente;
use App\Models\Equipement;
use App\Models\Reservation;
use App\Services\Amende;
use App\Services\RecommendationService;
use App\Services\ReservationService;
use DomainException;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Côté Demandeur : réserver, suivre, modifier une demande en attente, annuler, historique. */
class ReservationController extends Controller
{
    public function __construct(private ReservationService $service, private RecommendationService $ia)
    {
    }

    public function mes()
    {
        $user = auth()->user();
        $this->service->cloturerExpirees();

        return Inertia::render('Reservations/Mes', [
            'reservations' => $user->reservations()->with(['equipement', 'equipementPropose', 'prolongationEnCours'])->latest('date_debut')->get()
                ->map(fn ($r) => $r->dto() + [
                    'peut_prolonger' => $r->statut === Reservation::ACCEPTEE && $r->date_fin->isFuture() && ! $r->prolongationEnCours,
                    'peut_modifier' => $r->statut === Reservation::EN_ATTENTE,
                    'peut_annuler' => in_array($r->statut, [Reservation::EN_ATTENTE, Reservation::ALTERNATIVE], true)
                        || ($r->statut === Reservation::ACCEPTEE && $r->date_debut->isFuture()),
                ]),
            'limite' => $this->service->limite(),
            'actives' => $user->reservationsActives()->count(),
            'attentes' => Attente::with('equipement')->where('user_id', $user->id)->whereNull('notifie_at')->where('date_fin', '>', now())->orderBy('date_debut')->get()
                ->map(fn ($a) => [
                    'id' => $a->id, 'vignette' => $a->equipement->vignette_url, 'equipement' => $a->equipement->nom, 'equipement_id' => $a->equipement_id, 'quantite' => $a->quantite,
                    'date_debut' => $a->date_debut->format('Y-m-d H:i:s'), 'date_fin' => $a->date_fin->format('Y-m-d H:i:s'),
                ]),
            'bloque' => $this->ia->estBloque($user->id),
        ]);
    }

    public function create(Request $request)
    {
        return Inertia::render('Reservations/Form', $this->contexte() + [
            'reservation' => null,
            'equipement_id' => $request->integer('equipement') ?: null,
            'prefill' => array_filter([
                'debut' => $request->query('debut'), 'fin' => $request->query('fin'),
                'quantite' => $request->integer('quantite') ?: null,
            ]),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->valider($request);

        try {
            $this->service->creer($request->user(), $data);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect('/mes-reservations')->with('success', 'Demande envoyée. Le gestionnaire va l\'examiner.');
    }

    public function edit(Reservation $reservation)
    {
        abort_unless($reservation->user_id === auth()->id() && $reservation->statut === Reservation::EN_ATTENTE, 403);

        return Inertia::render('Reservations/Form', $this->contexte() + [
            'reservation' => [
                'id' => $reservation->id,
                'equipement_id' => $reservation->equipement_id,
                'quantite' => $reservation->quantite,
                'date_debut' => $reservation->date_debut->format('Y-m-d H:i:s'),
                'date_fin' => $reservation->date_fin->format('Y-m-d H:i:s'),
                'motif' => $reservation->motif,
            ],
            'equipement_id' => $reservation->equipement_id,
        ]);
    }

    public function update(Request $request, Reservation $reservation)
    {
        $data = $this->valider($request);

        try {
            $this->service->modifier($request->user(), $reservation, $data);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect('/mes-reservations')->with('success', 'Votre demande a été modifiée.');
    }

    public function annuler(Request $request, Reservation $reservation)
    {
        try {
            $this->service->annuler($request->user(), $reservation->load('equipement'));
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Réservation annulée.');
    }

    public function alternative(Request $request, Reservation $reservation)
    {
        $accepte = $request->boolean('accepte');
        try {
            $this->service->repondreAlternative($request->user(), $reservation->load(['equipement', 'equipementPropose']), $accepte);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $accepte ? 'Alternative acceptée : votre réservation est confirmée.' : 'Alternative refusée : la réservation est annulée.');
    }

    private function contexte(): array
    {
        return [
            // Noms et catégories seulement : aucune donnée de stock, de panne ou de réservation.
            'equipements' => Equipement::with('categorie')->orderBy('nom')->get()
                ->map(fn ($e) => [
                    'id' => $e->id,
                    'nom' => $e->nom,
                    'categorie' => $e->categorie?->nom,
                    'vignette' => $e->vignette_url,
                ]),
            'regles' => [
                'limite' => $this->service->limite(),
                'duree_max' => $this->service->dureeMaxJours(),
                'duree_max_salles' => $this->service->dureeMaxSallesJours(),
                'amendes_impayees' => $this->service->amendesImpayees(auth()->id()),
                'actives' => auth()->user()->reservationsActives()->count(),
                'amende_retard' => Amende::parJourRetard(),
                'amende_dommage' => Amende::dommage(),
            ],
        ];
    }

    private function valider(Request $request): array
    {
        return $request->validate([
            'equipement_id' => ['required', 'exists:equipements,id'],
            'quantite' => ['required', 'integer', 'min:1', 'max:1000'],
            'date_debut' => ['required', 'date'],
            'date_fin' => ['required', 'date'],
            'motif' => ['required', 'string', 'max:500'],
        ], [
            'equipement_id.required' => 'Choisissez un équipement.',
            'quantite.required' => 'Indiquez la quantité souhaitée.',
            'date_debut.required' => 'Indiquez la date et l\'heure de début.',
            'date_fin.required' => 'Indiquez la date et l\'heure de fin.',
            'motif.required' => 'Expliquez brièvement le motif de la demande.',
        ]);
    }
}
