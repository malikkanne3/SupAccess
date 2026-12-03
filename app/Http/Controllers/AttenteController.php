<?php

namespace App\Http\Controllers;

use App\Models\Attente;
use App\Models\Equipement;
use App\Services\ListeAttenteService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\Request;

/** Liste d'attente du demandeur : « prévenez-moi quand cet équipement se libère ». */
class AttenteController extends Controller
{
    public function store(Request $request, ListeAttenteService $service)
    {
        $data = $request->validate([
            'equipement_id' => ['required', 'exists:equipements,id'],
            'quantite' => ['required', 'integer', 'min:1', 'max:1000'],
            'date_debut' => ['required', 'date'],
            'date_fin' => ['required', 'date', 'after:date_debut'],
        ], ['date_fin.after' => 'La fin doit être postérieure au début.']);

        try {
            $service->ajouter($request->user(), Equipement::findOrFail($data['equipement_id']), (int) $data['quantite'], Carbon::parse($data['date_debut']), Carbon::parse($data['date_fin']));
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'C\'est noté : vous serez prévenu(e) dès que cet équipement se libère sur cette période.');
    }

    public function destroy(Request $request, Attente $attente)
    {
        abort_unless($attente->user_id === $request->user()->id, 403);
        $attente->delete();

        return back()->with('success', 'Alerte de disponibilité supprimée.');
    }
}
