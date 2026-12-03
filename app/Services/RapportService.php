<?php

namespace App\Services;

use App\Models\Equipement;
use App\Models\Prolongation;
use App\Models\Reservation;
use Carbon\Carbon;

/**
 * Rapports d'utilisation (cahier, section 8) :
 *  - Taux d'utilisation (%) = jours réservés / jours de la période (normalisé par la quantité en stock)
 *  - Disponibilité (%)      = 100 − taux d'utilisation
 *  - Classement équipements = tri par nombre de réservations
 */
class RapportService
{
    public function calculer(Carbon $du, Carbon $au): array
    {
        $debut = $du->copy()->startOfDay();
        $fin = $au->copy()->endOfDay();
        $jours = max(1, (int) ceil($debut->diffInSeconds($fin) / 86400));

        $reservations = Reservation::with(['equipement.categorie', 'demandeur'])
            ->whereIn('statut', [Reservation::ACCEPTEE, Reservation::TERMINEE, Reservation::RENDUE])
            ->where('date_debut', '<', $fin)->where('date_fin', '>', $debut)
            ->get();

        $parEquipement = [];
        $parCategorie = [];
        $parService = [];

        foreach ($reservations as $r) {
            $a = $r->date_debut->greaterThan($debut) ? $r->date_debut : $debut;
            $b = $r->date_fin->lessThan($fin) ? $r->date_fin : $fin;
            $joursReserves = max(0, $a->diffInSeconds($b) / 86400) * $r->quantite;

            $e = $r->equipement;
            $parEquipement[$e->id]['nb'] = ($parEquipement[$e->id]['nb'] ?? 0) + 1;
            $parEquipement[$e->id]['jours'] = ($parEquipement[$e->id]['jours'] ?? 0) + $joursReserves;

            $cat = $e->categorie?->nom ?? 'Sans catégorie';
            $parCategorie[$cat]['jours'] = ($parCategorie[$cat]['jours'] ?? 0) + $joursReserves;

            $svc = $r->demandeur->service ?: 'Non renseigné';
            $parService[$svc]['nb'] = ($parService[$svc]['nb'] ?? 0) + 1;
            $parService[$svc]['jours'] = ($parService[$svc]['jours'] ?? 0) + $joursReserves;
        }

        $equipements = [];
        $capaciteCategorie = [];
        foreach (Equipement::with('categorie')->orderBy('nom')->get() as $e) {
            $d = $parEquipement[$e->id] ?? ['nb' => 0, 'jours' => 0];
            $capacite = max(1, $e->quantite_totale) * $jours;
            $taux = min(100, round($d['jours'] / $capacite * 100, 1));
            $equipements[] = [
                'id' => $e->id, 'nom' => $e->nom, 'vignette' => $e->vignette_url, 'categorie' => $e->categorie?->nom ?? 'Sans catégorie',
                'reservations' => $d['nb'], 'jours_reserves' => round($d['jours'], 1),
                'taux_utilisation' => $taux, 'disponibilite' => round(100 - $taux, 1),
            ];
            $cat = $e->categorie?->nom ?? 'Sans catégorie';
            $capaciteCategorie[$cat] = ($capaciteCategorie[$cat] ?? 0) + $capacite;
        }
        usort($equipements, fn ($x, $y) => [$y['reservations'], $y['jours_reserves']] <=> [$x['reservations'], $x['jours_reserves']]);

        $categories = [];
        foreach ($capaciteCategorie as $nom => $cap) {
            $j = $parCategorie[$nom]['jours'] ?? 0;
            $categories[] = ['nom' => $nom, 'jours_reserves' => round($j, 1), 'taux_utilisation' => min(100, round($j / $cap * 100, 1))];
        }
        usort($categories, fn ($x, $y) => $y['taux_utilisation'] <=> $x['taux_utilisation']);

        $services = [];
        foreach ($parService as $nom => $d) {
            $services[] = ['nom' => $nom, 'reservations' => $d['nb'], 'jours_reserves' => round($d['jours'], 1)];
        }
        usort($services, fn ($x, $y) => $y['reservations'] <=> $x['reservations']);

        /* ---- Retards : retour plus d'une heure après la date de fin, ou équipement toujours pas rendu après la date de fin ---- */
        $finies = Reservation::with('equipement')->whereIn('statut', [Reservation::TERMINEE, Reservation::RENDUE])
            ->whereBetween('date_fin', [$debut, $fin])->get();
        $estRetard = fn (Reservation $r) => $r->statut === Reservation::TERMINEE
            ? $r->date_fin->lt(now()->subHour())
            : (bool) ($r->rendu_at && $r->rendu_at->gt($r->date_fin->copy()->addHour()));

        $retardsParEquipement = [];
        foreach ($finies->groupBy('equipement_id') as $id => $groupe) {
            $retards = $groupe->filter($estRetard)->count();
            $retardsParEquipement[] = [
                'id' => $id, 'nom' => $groupe->first()->equipement->nom, 'vignette' => $groupe->first()->equipement->vignette_url, 'retours' => $groupe->count(), 'retards' => $retards,
                'taux_retard' => round($retards / max(1, $groupe->count()) * 100, 1),
            ];
        }
        usort($retardsParEquipement, fn ($x, $y) => [$y['taux_retard'], $y['retards']] <=> [$x['taux_retard'], $x['retards']]);

        // Tendance : au plus ~12 points sur la période.
        $pas = max(1, (int) ceil($jours / 12));
        $tendance = [];
        for ($d = $debut->copy(); $d->lt($fin); $d->addDays($pas)) {
            $f = $d->copy()->addDays($pas);
            $periodeFinie = $finies->filter(fn ($r) => $r->date_fin->gte($d) && $r->date_fin->lt($f));
            $retardsPeriode = $periodeFinie->filter($estRetard)->count();
            $tendance[] = [
                'label' => $d->format('d/m'),
                'reservations' => $reservations->filter(fn ($r) => $r->date_debut->gte($d) && $r->date_debut->lt($f))->count(),
                'retours' => $periodeFinie->count(),
                'retards' => $retardsPeriode,
                'taux_retard' => $periodeFinie->count() ? round($retardsPeriode / $periodeFinie->count() * 100) : 0,
            ];
        }

        $nbRetards = $finies->filter($estRetard)->count();
        $etats = Reservation::whereBetween('rendu_at', [$debut, $fin])->whereNotNull('etat_retour')
            ->selectRaw('etat_retour, count(*) as n')->groupBy('etat_retour')->pluck('n', 'etat_retour');
        $prolongations = Prolongation::whereBetween('created_at', [$debut, $fin]);

        $creees = Reservation::whereBetween('created_at', [$debut, $fin]);
        $total = (clone $creees)->count();
        $acceptees = (clone $creees)->whereIn('statut', [Reservation::ACCEPTEE, Reservation::TERMINEE, Reservation::RENDUE])->count();

        return [
            'du' => $debut->toDateString(),
            'au' => $fin->toDateString(),
            'jours' => $jours,
            'resume' => [
                'demandes' => $total,
                'acceptees' => $acceptees,
                'refusees' => (clone $creees)->where('statut', Reservation::REFUSEE)->count(),
                'annulees' => (clone $creees)->where('statut', Reservation::ANNULEE)->count(),
                'taux_acceptation' => $total ? round($acceptees / $total * 100) : 0,
            ],
            'equipements' => $equipements,
            'categories' => $categories,
            'services' => $services,
            'retards' => [
                'retours' => $finies->count(),
                'retards' => $nbRetards,
                'taux_retard' => $finies->count() ? round($nbRetards / $finies->count() * 100, 1) : 0,
                'equipements' => array_slice($retardsParEquipement, 0, 10),
                'tendance' => $tendance,
            ],
            'etats_retour' => [
                'BON' => (int) ($etats['BON'] ?? 0), 'ABIME' => (int) ($etats['ABIME'] ?? 0), 'EN_PANNE' => (int) ($etats['EN_PANNE'] ?? 0),
            ],
            'amendes' => [
                'total' => (int) Reservation::whereBetween('rendu_at', [$debut, $fin])->sum('amende'),
                'nb' => Reservation::whereBetween('rendu_at', [$debut, $fin])->where('amende', '>', 0)->count(),
            ],
            'prolongations' => [
                'demandees' => (clone $prolongations)->count(),
                'acceptees' => (clone $prolongations)->where('statut', Prolongation::ACCEPTEE)->count(),
            ],
        ];
    }
}
