<?php

namespace App\Services;

use App\Models\Equipement;
use App\Models\Panne;
use App\Models\Reservation;
use DomainException;

/**
 * Déclaration d'une panne : réduit le stock, signale les réservations impactées (le gestionnaire décide).
 * Utilisé par la page « Pannes » et par le retour du matériel (état « en panne »).
 */
class PanneService
{
    public function __construct(private RecommendationService $ia)
    {
    }

    public function exemplairesSains(Equipement $e): int
    {
        return max(0, $e->quantite_totale - $e->quantiteEnPanne());
    }

    /** @return array{panne: Panne, impactees: \Illuminate\Support\Collection, recentes: int} */
    public function declarer(Equipement $equipement, int $quantite, string $description): array
    {
        $saines = $this->exemplairesSains($equipement);
        if ($saines < 1) {
            throw new DomainException('Tous les exemplaires de cet équipement sont déjà déclarés en panne.');
        }
        $quantite = max(1, min($quantite, $saines));

        $panne = $equipement->pannes()->create(['quantite' => $quantite, 'description' => $description]);
        Journal::noter('panne_declaree', "Panne déclarée sur « {$equipement->nom} » ({$quantite} exemplaire(s)) : {$description}", $equipement);

        $impactees = $equipement->reservations()->with(['equipement.categorie', 'demandeur'])->where('statut', Reservation::ACCEPTEE)
            ->where('date_fin', '>', now())->get()
            ->filter(fn ($r) => $equipement->quantiteDisponible($r->date_debut, $r->date_fin, $r->id) < $r->quantite);
        $impactees->each(fn ($r) => $this->ia->enregistrer($r));

        $recentes = $equipement->pannes()->where('created_at', '>=', now()->subDays(60))->count();

        if ($impactees->isNotEmpty()) {
            // Chaque demandeur dont la réservation est touchée est prévenu (sans détail de stock ni de panne).
            $impactees->each(fn ($r) => Notifier::envoyer(
                $r->demandeur,
                "Un incident technique touche votre réservation de {$equipement->nom}. Le gestionnaire va la traiter : vous serez prévenu(e) de la décision.",
                'warning', '/mes-reservations', true, CourrielFactory::panneDemandeur($r)
            ));

            // Le gestionnaire reçoit le détail (et l'alerte de panne récurrente dans le même mail).
            Notifier::gestionnaires(
                "Panne sur « {$equipement->nom} » : {$impactees->count()} réservation(s) acceptée(s) impactée(s). Annulez-les ou proposez un autre équipement.",
                'danger', '/demandes?vue=cours', true,
                CourrielFactory::panneGestionnaire($equipement, $quantite, $description, $impactees->values(), $recentes)
            );
        }

        if ($recentes >= 3) {
            Notifier::gestionnaires("Alerte : « {$equipement->nom} » est tombé en panne {$recentes} fois en 60 jours. Envisagez un remplacement.", 'warning', '/equipements/'.$equipement->id, $impactees->isEmpty());
        }

        return ['panne' => $panne, 'impactees' => $impactees, 'recentes' => $recentes];
    }

    public function resoudre(Panne $panne): void
    {
        $panne->resoudre();
        Journal::noter('panne_resolue', 'Panne résolue sur « '.$panne->equipement->nom.' ».', $panne->equipement);

        // Le stock est de nouveau disponible : on prévient ceux qui attendaient cet équipement.
        try {
            app(ListeAttenteService::class)->verifier($panne->equipement_id);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
