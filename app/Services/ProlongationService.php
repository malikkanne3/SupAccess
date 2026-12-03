<?php

namespace App\Services;

use App\Models\Parametre;
use App\Models\Prolongation;
use App\Models\Reservation;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Prolongation : le demandeur demande plus de temps, le gestionnaire valide ou refuse. */
class ProlongationService
{
    public function __construct(private RecommendationService $ia)
    {
    }

    public function demander(User $user, Reservation $r, Carbon $nouvelleFin, ?string $motif): Prolongation
    {
        if ($r->user_id !== $user->id) {
            throw new DomainException('Cette réservation ne vous appartient pas.');
        }
        if ($r->statut !== Reservation::ACCEPTEE || $r->date_fin->isPast()) {
            throw new DomainException('Seule une réservation acceptée et non terminée peut être prolongée.');
        }
        if ($r->prolongations()->where('statut', Prolongation::EN_ATTENTE)->exists()) {
            throw new DomainException('Une demande de prolongation est déjà en attente pour cette réservation.');
        }
        if ($this->ia->estBloque($user->id)) {
            throw new DomainException('Vos réservations sont bloquées après plusieurs retards : contactez le gestionnaire.');
        }

        $erreurs = [];
        if ($nouvelleFin->lte($r->date_fin)) {
            $erreurs['nouvelle_fin'] = 'La nouvelle date de fin doit être postérieure à la fin actuelle ('.$r->date_fin->format('d/m/Y H:i').').';
        }
        $max = (int) Parametre::valeur(Parametre::DUREE_MAX_JOURS, 7);
        if (! $erreurs && $max > 0 && $r->date_debut->diffInMinutes($nouvelleFin) > $max * 1440) {
            $erreurs['nouvelle_fin'] = "La durée totale d'un emprunt est limitée à {$max} jour(s).";
        }
        // Message neutre : le demandeur ne doit connaître ni le stock ni les réservations des autres.
        if (! $erreurs && $r->equipement->quantiteDisponible($r->date_fin, $nouvelleFin, $r->id) < $r->quantite) {
            $erreurs['nouvelle_fin'] = 'Cet équipement n\'est pas disponible plus longtemps. Choisissez une date de fin plus proche.';
        }
        if ($erreurs) {
            throw ValidationException::withMessages($erreurs);
        }

        $p = Prolongation::create([
            'reservation_id' => $r->id, 'user_id' => $user->id, 'nouvelle_fin' => $nouvelleFin,
            'motif' => $motif, 'statut' => Prolongation::EN_ATTENTE,
        ]);
        $p->setRelation('reservation', $r);
        $p->setRelation('demandeur', $user);

        Journal::noter('prolongation_demandee', "{$user->name} demande à prolonger « {$r->equipement->nom} » jusqu'au {$nouvelleFin->format('d/m/Y H:i')}.", $p, $user);
        Notifier::gestionnaires(
            "{$user->name} demande à prolonger « {$r->equipement->nom} » jusqu'au {$nouvelleFin->format('d/m H:i')}.",
            'info', '/demandes?vue=prolongations', true, CourrielFactory::prolongationDemandee($p)
        );

        return $p;
    }

    public function annulerDemande(User $user, Prolongation $p): void
    {
        if ($p->user_id !== $user->id || $p->statut !== Prolongation::EN_ATTENTE) {
            throw new DomainException('Cette demande de prolongation ne peut plus être annulée.');
        }
        $p->update(['statut' => Prolongation::ANNULEE, 'traitee_at' => now()]);
    }

    public function accepter(User $g, Prolongation $p): void
    {
        DB::transaction(function () use ($g, $p) {
            $p->refresh();
            if ($p->statut !== Prolongation::EN_ATTENTE) {
                throw new DomainException('Cette demande a déjà été traitée.');
            }
            $r = $p->reservation()->with('equipement', 'demandeur')->first();
            $r->equipement()->lockForUpdate()->first();

            if ($r->statut !== Reservation::ACCEPTEE || $r->date_fin->isPast()) {
                throw new DomainException('La réservation est déjà terminée : elle ne peut plus être prolongée.');
            }
            if ($r->equipement->quantiteDisponible($r->date_fin, $p->nouvelle_fin, $r->id) < $r->quantite) {
                throw new DomainException("Impossible d'accepter : l'équipement n'est plus disponible en quantité suffisante sur la période de prolongation.");
            }

            $r->update(['date_fin' => $p->nouvelle_fin, 'rappel_veille_at' => null]);
            $p->update(['statut' => Prolongation::ACCEPTEE, 'gestionnaire_id' => $g->id, 'traitee_at' => now()]);
            $p->setRelation('reservation', $r);

            Journal::noter('prolongation_acceptee', "Prolongation de « {$r->equipement->nom} » acceptée jusqu'au {$p->nouvelle_fin->format('d/m/Y H:i')} (demandeur : {$r->demandeur->name}).", $p, $g);
            Notifier::envoyer(
                $r->demandeur,
                "Votre prolongation de {$r->equipement->nom} est acceptée : retour au plus tard le {$p->nouvelle_fin->format('d/m à H:i')}.",
                'success', '/mes-reservations', true, CourrielFactory::prolongationAcceptee($p, $g)
            );
        });
    }

    public function refuser(User $g, Prolongation $p, string $raison): void
    {
        if ($p->statut !== Prolongation::EN_ATTENTE) {
            throw new DomainException('Cette demande a déjà été traitée.');
        }
        $r = $p->reservation()->with('equipement', 'demandeur')->first();
        $p->update(['statut' => Prolongation::REFUSEE, 'motif_refus' => $raison, 'gestionnaire_id' => $g->id, 'traitee_at' => now()]);
        $p->setRelation('reservation', $r);

        Journal::noter('prolongation_refusee', "Prolongation de « {$r->equipement->nom} » refusée (demandeur : {$r->demandeur->name}). Motif : {$raison}", $p, $g);
        Notifier::envoyer(
            $r->demandeur,
            "Votre prolongation de {$r->equipement->nom} n'a pas été acceptée. Motif : {$raison}",
            'danger', '/mes-reservations', true, CourrielFactory::prolongationRefusee($p, $g, $raison)
        );
    }
}
