<?php

namespace App\Http\Controllers;

use App\Models\Prolongation;
use App\Models\Reservation;
use App\Services\ProlongationService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\Request;

/** Prolongation : le demandeur demande (store, annuler), le gestionnaire valide (accepter, refuser). */
class ProlongationController extends Controller
{
    public function __construct(private ProlongationService $service)
    {
    }

    public function store(Request $request, Reservation $reservation)
    {
        $data = $request->validate([
            'nouvelle_fin' => ['required', 'date'],
            'motif' => ['nullable', 'string', 'max:250'],
        ], ['nouvelle_fin.required' => 'Indiquez la nouvelle date et heure de fin.', 'nouvelle_fin.date' => "Cette date n'est pas valide."]);

        try {
            $this->service->demander($request->user(), $reservation->load('equipement'), Carbon::parse($data['nouvelle_fin']), $data['motif'] ?? null);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Demande de prolongation envoyée. Le gestionnaire va l\'examiner.');
    }

    public function annuler(Request $request, Prolongation $prolongation)
    {
        try {
            $this->service->annulerDemande($request->user(), $prolongation);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Demande de prolongation annulée.');
    }

    public function accepter(Request $request, Prolongation $prolongation)
    {
        try {
            $this->service->accepter($request->user(), $prolongation);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Prolongation acceptée. Le demandeur est prévenu.');
    }

    public function refuser(Request $request, Prolongation $prolongation)
    {
        $data = $request->validate(['motif_refus' => ['required', 'string', 'max:250']], ['motif_refus.required' => 'Indiquez le motif : il sera communiqué au demandeur.']);

        try {
            $this->service->refuser($request->user(), $prolongation, $data['motif_refus']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Prolongation refusée. Le demandeur est prévenu.');
    }
}
