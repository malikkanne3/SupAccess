<?php

namespace App\Http\Controllers;

use App\Models\Equipement;
use Illuminate\Http\Request;

/** Équipements favoris du demandeur : un clic pour ajouter ou retirer. */
class FavoriController extends Controller
{
    public function basculer(Request $request, Equipement $equipement)
    {
        $resultat = $request->user()->favoris()->toggle($equipement->id);
        $ajoute = count($resultat['attached']) > 0;

        return back()->with('success', $ajoute
            ? "« {$equipement->nom} » ajouté à vos favoris."
            : "« {$equipement->nom} » retiré de vos favoris.");
    }
}
