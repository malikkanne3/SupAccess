<?php

namespace App\Http\Controllers;

use App\Models\Equipement;
use App\Models\Panne;
use App\Services\PanneService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PanneController extends Controller
{
    public function index()
    {
        return Inertia::render('Pannes/Index', [
            'pannes' => Panne::with('equipement')->orderByRaw('resolue_at is null desc')->latest()->take(80)->get()->map(fn ($p) => [
                'id' => $p->id,
                'equipement' => $p->equipement->nom,
                'equipement_photo' => $p->equipement->vignette_url,
                'equipement_id' => $p->equipement_id,
                'quantite' => $p->quantite,
                'description' => $p->description,
                'declaree' => $p->created_at->format('Y-m-d H:i:s'),
                'resolue' => $p->resolue_at?->format('Y-m-d H:i:s'),
            ]),
            'equipements' => Equipement::withSum('pannesActives as panne_qty', 'quantite')->orderBy('nom')->get()
                ->map(fn ($e) => ['id' => $e->id, 'nom' => $e->nom, 'sain' => max(0, $e->quantite_totale - $e->quantiteEnPanne())]),
        ]);
    }

    /** Déclarer une panne : réduit le stock disponible, signale les réservations impactées (le gestionnaire décide). */
    public function store(Request $request, Equipement $equipement, PanneService $pannes)
    {
        $saines = $pannes->exemplairesSains($equipement);
        if ($saines < 1) {
            return back()->with('error', 'Tous les exemplaires de cet équipement sont déjà déclarés en panne.');
        }

        $data = $request->validate([
            'quantite' => ['required', 'integer', 'min:1', 'max:'.$saines],
            'description' => ['required', 'string', 'max:500'],
        ], [
            'quantite.max' => "Il ne reste que {$saines} exemplaire(s) en état de marche.",
            'description.required' => 'Décrivez brièvement la panne.',
        ]);

        $resultat = $pannes->declarer($equipement, (int) $data['quantite'], $data['description']);
        $nb = $resultat['impactees']->count();

        return back()->with('success', 'Panne enregistrée'.($nb > 0 ? " — {$nb} réservation(s) à traiter." : '.'));
    }

    public function resoudre(Panne $panne, PanneService $pannes)
    {
        $pannes->resoudre($panne->load('equipement'));

        return back()->with('success', 'Panne marquée comme résolue : le stock est de nouveau disponible.');
    }
}
