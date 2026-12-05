<?php

namespace App\Http\Controllers;

use App\Models\Equipement;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Étiquettes QR à imprimer et coller sur le matériel (gestionnaire). */
class EtiquetteController extends Controller
{
    public function show(Equipement $equipement)
    {
        return $this->rendre(collect([$equipement->load('categorie')]), true);
    }

    public function index(Request $request)
    {
        $ids = collect(explode(',', (string) $request->query('ids')))->filter(fn ($i) => ctype_digit($i))->all();

        return $this->rendre(
            Equipement::with('categorie')->when($ids, fn ($q) => $q->whereIn('id', $ids))->orderBy('nom')->get(),
            false
        );
    }

    private function rendre($equipements, bool $solo)
    {
        return Inertia::render('Equipements/Etiquettes', [
            'solo' => $solo,
            'etiquettes' => $equipements->map(fn (Equipement $e) => [
                'id' => $e->id, 'nom' => $e->nom, 'code' => $e->code, 'categorie' => $e->categorie?->nom,
                'url' => $e->urlScan(), 'vignette' => $e->vignette_url,
            ])->values(),
        ]);
    }
}
