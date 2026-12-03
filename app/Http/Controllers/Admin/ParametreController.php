<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Parametre;
use App\Services\Amende;
use App\Services\Journal;
use App\Services\RecommendationService;
use App\Services\ReservationService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ParametreController extends Controller
{
    public function edit(ReservationService $service, RecommendationService $ia)
    {
        return Inertia::render('Admin/Parametres', [
            'parametres' => [
                'limite' => $service->limite(),
                'duree_max' => $service->dureeMaxJours(),
                'seuil_retards' => $ia->seuilBlocage(),
                'fenetre_retards' => $ia->fenetreRetardsJours(),
                'amende_retard' => Amende::parJourRetard(),
                'amende_dommage' => Amende::dommage(),
            ],
        ]);
    }

    /** Use case « Configurer la limite de réservations actives » (+ durée maximale d'un emprunt). */
    public function update(Request $request)
    {
        $data = $request->validate([
            'limite' => ['required', 'integer', 'min:1', 'max:20'],
            'duree_max' => ['required', 'integer', 'min:1', 'max:30'],
            'seuil_retards' => ['required', 'integer', 'min:0', 'max:20'],
            'fenetre_retards' => ['required', 'integer', 'min:7', 'max:365'],
            'amende_retard' => ['required', 'integer', 'min:0', 'max:1000000'],
            'amende_dommage' => ['required', 'integer', 'min:0', 'max:10000000'],
        ], [
            'amende_retard.required' => 'Indiquez le montant de l\'amende par jour de retard (0 pour aucune amende).',
            'amende_dommage.required' => 'Indiquez le montant de l\'amende pour un matériel endommagé (0 pour aucune amende).',
            'seuil_retards.required' => 'Indiquez le nombre de retards à partir duquel un demandeur est bloqué (0 pour désactiver).',
            'fenetre_retards.min' => 'La période prise en compte doit être d\'au moins 7 jours.',
            'limite.required' => 'Indiquez le nombre maximal de réservations actives.',
            'duree_max.required' => "Indiquez la durée maximale d'un emprunt.",
            'duree_max.max' => "La durée maximale ne peut pas dépasser 30 jours.",
        ]);

        Parametre::definir(Parametre::LIMITE_RESERVATIONS, $data['limite'], $request->user()->id);
        Parametre::definir(Parametre::DUREE_MAX_JOURS, $data['duree_max'], $request->user()->id);
        Parametre::definir(Parametre::SEUIL_BLOCAGE_RETARDS, $data['seuil_retards'], $request->user()->id);
        Parametre::definir(Parametre::FENETRE_RETARDS_JOURS, $data['fenetre_retards'], $request->user()->id);
        Parametre::definir(Parametre::AMENDE_RETARD_JOUR, $data['amende_retard'], $request->user()->id);
        Parametre::definir(Parametre::AMENDE_DOMMAGE, $data['amende_dommage'], $request->user()->id);
        Journal::noter('parametres', "Paramètres modifiés : {$data['limite']} réservation(s) actives, durée max {$data['duree_max']} j, blocage à {$data['seuil_retards']} retard(s) sur {$data['fenetre_retards']} j, amende {$data['amende_retard']} FCFA/jour de retard et {$data['amende_dommage']} FCFA pour matériel endommagé.");

        return back()->with('success', 'Paramètres enregistrés : ils s\'appliquent aux prochaines demandes.');
    }
}
