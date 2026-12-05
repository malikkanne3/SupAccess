<?php

namespace App\Services;

use App\Models\Equipement;
use App\Models\Parametre;
use App\Models\Reservation;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/** Règles métier du cahier des charges (section 5) + workflow complet d'une réservation. */
class ReservationService
{
    public function __construct(private RecommendationService $ia)
    {
    }

    public function limite(): int
    {
        return (int) Parametre::valeur(Parametre::LIMITE_RESERVATIONS, 2);
    }

    public function dureeMaxJours(): int
    {
        return (int) Parametre::valeur(Parametre::DUREE_MAX_JOURS, 7);
    }

    /** Durée maximale d'une réservation de salle (3 jours par défaut). */
    public function dureeMaxSallesJours(): int
    {
        return (int) Parametre::valeur(Parametre::DUREE_MAX_SALLES_JOURS, 3);
    }

    /** Total (FCFA) des amendes enregistrées au retour et pas encore payées. */
    public function amendesImpayees(int $userId): int
    {
        return (int) Reservation::where('user_id', $userId)->where('amende', '>', 0)->whereNull('amende_payee_at')->sum('amende');
    }

    /** Le gestionnaire enregistre le paiement d'une amende : le demandeur peut de nouveau réserver. */
    public function marquerAmendePayee(User $g, Reservation $r): void
    {
        if ((int) $r->amende <= 0) {
            throw new DomainException("Cette réservation n'a pas d'amende.");
        }
        if ($r->amende_payee_at) {
            throw new DomainException('Cette amende est déjà marquée comme payée.');
        }

        $r->update(['amende_payee_at' => now()]);
        $r->loadMissing('equipement', 'demandeur');

        Journal::noter('amende_payee', 'Amende de '.Amende::format((int) $r->amende)." payée par {$r->demandeur->name} ({$r->equipement->nom}).", $r, $g);
        Notifier::envoyer($r->demandeur, 'Votre amende de '.Amende::format((int) $r->amende).' est enregistrée comme payée. Vous pouvez de nouveau réserver.', 'success', '/mes-reservations', false);
    }

    /* ------------------------------------------------------------------ Règles métier */

    public function verifierRegles(User $user, Equipement $e, int $quantite, Carbon $debut, Carbon $fin, ?int $ignorerId = null): void
    {
        $erreurs = [];

        // Blocage après plusieurs retards (seuil réglé par l'admin dans « Paramètres »).
        if ($this->ia->estBloque($user->id)) {
            throw ValidationException::withMessages(['equipement_id' => 'Vos réservations sont bloquées : vous avez cumulé '
                .$this->ia->retardsRecents($user->id).' retard(s) récent(s). Rapportez le matériel en retard et contactez le gestionnaire pour être débloqué.']);
        }

        // Amende impayée : aucune nouvelle réservation tant qu'elle n'est pas réglée (même s'il reste des réservations dans la limite).
        $impayees = $this->amendesImpayees($user->id);
        if ($impayees > 0) {
            throw ValidationException::withMessages(['equipement_id' => 'Vous avez une amende impayée de '.Amende::format($impayees)
                .'. Réglez-la auprès du gestionnaire pour pouvoir réserver de nouveau.']);
        }

        if ($quantite < 1) {
            $erreurs['quantite'] = 'La quantité doit être au moins 1.';
        }
        if ($debut->gte($fin)) {                                           // date début < date fin
            $erreurs['date_fin'] = 'La date de fin doit être postérieure à la date de début.';
        }
        if ($debut->lt(now()->subMinutes(10))) {
            $erreurs['date_debut'] = 'La date de début ne peut pas être dans le passé.';
        }
        $e->loadMissing('categorie');
        $maxSalle = $this->dureeMaxSallesJours();
        $max = $this->dureeMaxJours();
        if ($e->estSalle() && $maxSalle > 0 && ! isset($erreurs['date_fin']) && $debut->diffInMinutes($fin) > $maxSalle * 1440) {
            $erreurs['date_fin'] = "Une salle ne peut pas être réservée plus de {$maxSalle} jour(s).";
        } elseif ($max > 0 && ! isset($erreurs['date_fin']) && $debut->diffInMinutes($fin) > $max * 1440) {
            $erreurs['date_fin'] = "La durée d'un emprunt est limitée à {$max} jour(s).";
        }

        if (! $erreurs) {
            // Un message unique : le demandeur ne doit connaître ni le stock, ni les pannes, ni les réservations des autres.
            $indisponible = 'Cet équipement n\'est pas disponible en quantité suffisante sur cette période. Essayez d\'autres dates ou une quantité plus petite.';
            if ($e->quantiteEnPanne() >= $e->quantite_totale) {              // en panne = non réservable
                $erreurs['equipement_id'] = $indisponible;
            } elseif ($quantite > $e->quantiteDisponible($debut, $fin, $ignorerId)) {   // pas de double réservation
                $erreurs['quantite'] = $indisponible;
            }
        }

        $limite = $this->limite();                                          // X réservations actives max
        if ($limite > 0 && $user->reservationsActives($ignorerId)->count() >= $limite) {
            $erreurs['equipement_id'] = "Vous avez atteint la limite de {$limite} réservation(s) active(s). Rendez un équipement ou annulez une demande.";
        }

        if ($erreurs) {
            throw ValidationException::withMessages($erreurs);
        }
    }

    /* ------------------------------------------------------------------ Côté demandeur */

    public function creer(User $user, array $d): Reservation
    {
        return DB::transaction(function () use ($user, $d) {
            $e = Equipement::lockForUpdate()->findOrFail($d['equipement_id']);
            $debut = Carbon::parse($d['date_debut']);
            $fin = Carbon::parse($d['date_fin']);
            $this->verifierRegles($user, $e, (int) $d['quantite'], $debut, $fin);

            $r = Reservation::create([
                'equipement_id' => $e->id,
                'user_id' => $user->id,
                'quantite' => (int) $d['quantite'],
                'date_debut' => $debut,
                'date_fin' => $fin,
                'motif' => $d['motif'],
                'statut' => Reservation::EN_ATTENTE,
            ]);
            $r->load('equipement');
            $this->ia->enregistrer($r);

            // Mail du gestionnaire : détails de la demande + recommandation de l'IA.
            $r->setRelation('demandeur', $user);
            $analyse = $this->ia->analyser($r);
            $alternative = $analyse['alternative_id'] ? Equipement::find($analyse['alternative_id']) : null;
            $passees = Reservation::where('user_id', $user->id)->where('id', '!=', $r->id);
            $historique = [
                'total' => (clone $passees)->count(),
                'rendues' => (clone $passees)->where('statut', Reservation::RENDUE)->count(),
                'retards' => $this->ia->retardsDuDemandeur($user->id),
            ];

            Notifier::gestionnaires(
                "Nouvelle demande : {$user->name}".($user->service ? " ({$user->service})" : '')." souhaite réserver {$e->nom} ×{$r->quantite} du {$debut->format('d/m/Y H:i')} au {$fin->format('d/m/Y H:i')}.",
                'info', '/demandes', true,
                CourrielFactory::nouvelleDemande($r, $analyse, $alternative?->nom, $e->quantiteDisponible($debut, $fin, $r->id), $e->quantite_totale, $historique)
            );
            Notifier::envoyer(
                $user, "Votre demande pour « {$e->nom} » est enregistrée. Elle sera examinée par le gestionnaire.", 'success', '/mes-reservations', true,
                CourrielFactory::demandeEnregistree($r, $user->reservationsActives()->count(), $this->limite())
            );

            return $r;
        });
    }

    public function modifier(User $user, Reservation $r, array $d): Reservation
    {
        if ($r->user_id !== $user->id || $r->statut !== Reservation::EN_ATTENTE) {
            throw new DomainException('Seule une demande en attente peut être modifiée par son auteur.');
        }
        return DB::transaction(function () use ($user, $r, $d) {
            $e = Equipement::lockForUpdate()->findOrFail($d['equipement_id']);
            $debut = Carbon::parse($d['date_debut']);
            $fin = Carbon::parse($d['date_fin']);
            $this->verifierRegles($user, $e, (int) $d['quantite'], $debut, $fin, $r->id);

            $r->modifier([
                'equipement_id' => $e->id,
                'quantite' => (int) $d['quantite'],
                'date_debut' => $debut,
                'date_fin' => $fin,
                'motif' => $d['motif'],
            ]);
            $r->load('equipement');
            $this->ia->enregistrer($r);
            Notifier::gestionnaires("{$user->name} a modifié sa demande pour {$e->nom}.", 'info', '/demandes', false);

            return $r;
        });
    }

    public function annuler(User $user, Reservation $r): void
    {
        $peut = $r->user_id === $user->id
            && ($r->statut === Reservation::EN_ATTENTE
                || $r->statut === Reservation::ALTERNATIVE
                || ($r->statut === Reservation::ACCEPTEE && $r->date_debut->isFuture()));
        if (! $peut) {
            throw new DomainException("Cette réservation ne peut plus être annulée (déjà commencée ou clôturée).");
        }
        $r->annuler('Annulée par le demandeur');
        Notifier::gestionnaires("{$user->name} a annulé sa réservation de {$r->equipement->nom}.", 'warning', '/demandes', false);
        $this->liberer($r->equipement_id);
    }

    /** Option A : le demandeur confirme ou refuse l'alternative ; un refus annule la réservation. */
    public function repondreAlternative(User $user, Reservation $r, bool $accepte): void
    {
        if ($r->user_id !== $user->id || $r->statut !== Reservation::ALTERNATIVE || ! $r->equipement_propose_id) {
            throw new DomainException("Aucune alternative en attente de votre réponse.");
        }
        $alt = $r->equipementPropose;

        if (! $accepte) {
            $r->annuler("Alternative « {$alt->nom} » refusée par le demandeur");
            Notifier::gestionnaires("{$user->name} a refusé l'alternative « {$alt->nom} » : la réservation est annulée.", 'warning', '/demandes');
            $this->liberer($r->equipement_id);
            return;
        }

        $dispo = $alt->quantiteDisponible($r->date_debut, $r->date_fin, $r->id);
        if ($dispo < $r->quantite) {
            throw ValidationException::withMessages(['alternative' => "« {$alt->nom} » n'est plus disponible sur cette période. Contactez le gestionnaire."]);
        }
        $r->update(['equipement_id' => $alt->id, 'equipement_propose_id' => null, 'statut' => Reservation::ACCEPTEE]);
        Notifier::gestionnaires("{$user->name} a accepté l'alternative « {$alt->nom} ».", 'success', '/demandes', false);
    }

    /* ------------------------------------------------------------------ Côté gestionnaire */

    public function accepter(User $g, Reservation $r): void
    {
        DB::transaction(function () use ($g, $r) {
            Equipement::lockForUpdate()->find($r->equipement_id);
            if ($r->date_fin->isPast()) {
                throw new DomainException('Cette demande est expirée : la période est déjà passée.');
            }
            if ($r->equipement->quantiteDisponible($r->date_debut, $r->date_fin, $r->id) < $r->quantite) {
                throw new DomainException("Impossible d'accepter : l'équipement n'est plus disponible en quantité suffisante sur la période.");
            }
            $r->accepter($g);
            $this->ia->decision($r, 'ACCEPTEE');
            Journal::noter('demande_acceptee', "Demande acceptée : {$r->equipement->nom} ×{$r->quantite} pour {$r->demandeur->name} (du {$r->date_debut->format('d/m/Y H:i')} au {$r->date_fin->format('d/m/Y H:i')}).", $r, $g);
            Notifier::envoyer($r->demandeur, "Bonne nouvelle : votre réservation de {$r->equipement->nom} (du {$r->date_debut->format('d/m H:i')} au {$r->date_fin->format('d/m H:i')}) est acceptée.", 'success', '/mes-reservations', true, CourrielFactory::acceptee($r, $g));
        });
    }

    public function refuser(User $g, Reservation $r, string $raison): void
    {
        $etait = $r->statut;
        $r->refuser($g, $raison);
        $this->ia->decision($r, $etait === Reservation::EN_ATTENTE ? 'REFUSEE' : 'ANNULEE');
        $verbe = $etait === Reservation::EN_ATTENTE ? 'refusée' : 'annulée';
        Journal::noter('demande_refusee', "Demande {$verbe} : {$r->equipement->nom} ×{$r->quantite} de {$r->demandeur->name}. Motif : {$raison}", $r, $g);
        $this->liberer($r->equipement_id);
        Notifier::envoyer($r->demandeur, "Votre réservation de {$r->equipement->nom} a été {$verbe}. Motif : {$raison}", 'danger', '/mes-reservations', true, CourrielFactory::refusee($r, $g, $raison, $etait !== Reservation::EN_ATTENTE));
    }

    public function proposerAlternative(User $g, Reservation $r, int $equipementId): void
    {
        if (! in_array($r->statut, [Reservation::EN_ATTENTE, Reservation::ACCEPTEE], true)) {
            throw new DomainException('Une alternative ne peut être proposée que pour une demande en attente ou acceptée.');
        }
        if ($equipementId === $r->equipement_id) {
            throw new DomainException("L'alternative doit être un autre équipement.");
        }
        $alt = Equipement::findOrFail($equipementId);
        if ($alt->quantiteDisponible($r->date_debut, $r->date_fin) < $r->quantite) {
            throw new DomainException("« {$alt->nom} » n'est pas disponible en quantité suffisante sur la période.");
        }
        $r->update(['statut' => Reservation::ALTERNATIVE, 'equipement_propose_id' => $alt->id, 'gestionnaire_id' => $g->id]);
        $this->ia->decision($r, 'ALTERNATIVE');
        Journal::noter('alternative_proposee', "Alternative proposée à {$r->demandeur->name} : « {$alt->nom} » à la place de « {$r->equipement->nom} ».", $r, $g);
        $alt->loadMissing('categorie');
        Notifier::envoyer($r->demandeur, "Le gestionnaire vous propose « {$alt->nom} » à la place de {$r->equipement->nom}. Confirmez ou refusez depuis « Mes réservations ».", 'warning', '/mes-reservations', true, CourrielFactory::alternative($r, $alt, $g));
    }

    /**
     * Remise du matériel au demandeur, enregistrée par le gestionnaire (souvent après avoir scanné le QR code de l'équipement).
     * Possible à partir de 12 h avant le début de la réservation.
     */
    public function marquerRemis(User $g, Reservation $r): void
    {
        if ($r->statut !== Reservation::ACCEPTEE) {
            throw new DomainException('Seule une réservation acceptée peut être remise au demandeur.');
        }
        if ($r->remis_at) {
            throw new DomainException('La remise de cette réservation est déjà enregistrée.');
        }
        if ($r->date_debut->gt(now()->addHours(12))) {
            throw new DomainException('Cette réservation commence le '.$r->date_debut->format('d/m/Y à H:i').' : la remise est possible 12 h avant le début.');
        }

        $r->update(['remis_at' => now(), 'remis_par' => $g->id]);
        $r->loadMissing('equipement.categorie', 'demandeur');

        Journal::noter('remise_enregistree', "Remise de « {$r->equipement->nom} » ×{$r->quantite} à {$r->demandeur->name} (retour attendu le {$r->date_fin->format('d/m/Y H:i')}).", $r, $g);
        Notifier::envoyer(
            $r->demandeur,
            "La remise de {$r->equipement->nom} est enregistrée : à rapporter au plus tard le {$r->date_fin->format('d/m à H:i')}.",
            'info', '/mes-reservations', true, CourrielFactory::remiseEnregistree($r)
        );
    }

    public const ETATS_RETOUR = ['BON' => 'bon état', 'ABIME' => 'abîmé', 'EN_PANNE' => 'en panne'];

    /**
     * Retour du matériel avec son état : BON, ABIME (noté) ou EN_PANNE (une panne est alors créée automatiquement).
     */
    public function marquerRendu(User $g, Reservation $r, string $etat = 'BON', ?string $note = null, ?int $quantitePanne = null): void
    {
        if (! array_key_exists($etat, self::ETATS_RETOUR)) {
            $etat = 'BON';
        }
        $r->marquerRendu($g);
        $amende = Amende::pourRetour($r, $etat, $r->rendu_at ?? now());
        $r->update(['etat_retour' => $etat, 'note_retour' => $note, 'jours_retard' => $amende['jours'], 'amende' => $amende['total']]);

        Journal::noter('retour_enregistre', "Retour de « {$r->equipement->nom} » ×{$r->quantite} ({$r->demandeur->name}) : ".self::ETATS_RETOUR[$etat].($note ? ". {$note}" : '').($amende['total'] > 0 ? ' Amende : '.Amende::format($amende['total']).'.' : '.'), $r, $g);

        if ($etat === 'EN_PANNE') {
            try {
                $q = max(1, min($quantitePanne ?: $r->quantite, $r->quantite));
                app(PanneService::class)->declarer($r->equipement, $q, 'Constatée au retour (RES-'.str_pad((string) $r->id, 5, '0', STR_PAD_LEFT).') : '.($note ?: 'équipement rendu en panne'));
            } catch (DomainException $e) {
                // tous les exemplaires étaient déjà déclarés en panne : rien de plus à créer
            }
        }

        // Le demandeur reçoit un e-mail : retour enregistré, état constaté et amende éventuelle.
        Notifier::envoyer(
            $r->demandeur,
            "Le retour de {$r->equipement->nom} est enregistré".($amende['total'] > 0 ? ' — amende : '.Amende::format($amende['total']).'.' : '. Merci !'),
            $amende['total'] > 0 ? 'warning' : 'success', '/mes-reservations', true, CourrielFactory::retourEnregistre($r->fresh(['equipement.categorie', 'demandeur']), $amende)
        );
        $this->liberer($r->equipement_id);
    }

    public function relancer(Reservation $r, ?User $g = null): void
    {
        if ($r->statut !== Reservation::TERMINEE) {
            throw new DomainException("Seul un équipement non rendu après la date de fin peut faire l'objet d'une relance.");
        }
        Notifier::envoyer($r->demandeur, "Rappel : {$r->equipement->nom} (×{$r->quantite}) devait être rendu le {$r->date_fin->format('d/m/Y à H:i')}. Merci de le rapporter au gestionnaire dès que possible.", 'danger', '/mes-reservations', true, CourrielFactory::relance($r, $g ?? $r->gestionnaire));
    }

    /* ------------------------------------------------------------------ Automatismes */

    /** Marquage automatique « Terminée » après la date de fin + mail de retour ; expire les demandes non traitées. */
    public function cloturerExpirees(): int
    {
        $n = 0;
        Reservation::with(['equipement', 'demandeur'])->where('statut', Reservation::ACCEPTEE)->where('date_fin', '<=', now())->get()
            ->each(function (Reservation $r) use (&$n) {
                $r->terminer();
                Notifier::envoyer($r->demandeur, "Votre réservation de {$r->equipement->nom} est terminée. Merci de retourner l'équipement au gestionnaire, qui le marquera comme rendu.", 'warning', '/mes-reservations', true, CourrielFactory::rappelRetour($r));
                $n++;
            });

        Reservation::with(['equipement', 'demandeur'])->whereIn('statut', [Reservation::EN_ATTENTE, Reservation::ALTERNATIVE])->where('date_fin', '<=', now())->get()
            ->each(function (Reservation $r) {
                $r->annuler('Demande expirée (non traitée avant la fin de la période)');
                Notifier::envoyer($r->demandeur, "Votre demande pour {$r->equipement->nom} a expiré faute de traitement avant la fin de la période.", 'info', '/mes-reservations', false);
            });

        $this->rappelerEcheances();

        $this->traiterRetardsLongs();

        return $n;
    }

    /**
     * Retard de plus de 3 jours : l'IA désactive automatiquement le compte du demandeur, le prévient,
     * informe les gestionnaires et alerte l'administration (une seule fois par réservation).
     * Appelé par le planificateur et, en filet de sécurité, avec la clôture des réservations.
     * La réactivation reste une décision de l'administration (page « Utilisateurs »).
     */
    public function traiterRetardsLongs(): int
    {
        $retards = Reservation::with(['equipement.categorie', 'demandeur', 'gestionnaire'])
            ->where('statut', Reservation::TERMINEE)
            ->where('date_fin', '<=', now()->subDays(RecommendationService::DELAI_DESACTIVATION_JOURS))
            ->whereNull('alerte_admin_at')
            ->get();

        if ($retards->isEmpty()) {
            return 0;
        }

        $enAttente = Reservation::where('statut', Reservation::TERMINEE)->count();
        $traitees = 0;

        foreach ($retards as $r) {
            // On « réserve » le traitement d'abord : deux requêtes simultanées ne le font pas deux fois.
            if (Reservation::whereKey($r->id)->whereNull('alerte_admin_at')->update(['alerte_admin_at' => now()]) === 0) {
                continue;
            }

            $desactive = false;
            if ($this->ia->doitDesactiver($r)) {
                $r->demandeur->update(['actif' => false]);
                $desactive = true;
                Log::notice("SupAccess : compte de {$r->demandeur->email} désactivé automatiquement (équipement non rendu depuis plus de ".RecommendationService::DELAI_DESACTIVATION_JOURS.' jours, réservation #'.$r->id.').');

                Notifier::courriel($r->demandeur, CourrielFactory::compteDesactive($r));   // pas de cloche : le compte n'est plus accessible
                Notifier::gestionnaires(
                    "Le compte de {$r->demandeur->name} a été désactivé automatiquement : {$r->equipement->nom} n'est pas rendu depuis plus de ".RecommendationService::DELAI_DESACTIVATION_JOURS.' jours.',
                    'danger', '/demandes?vue=retours', false
                );
            }

            if (Notifier::admins(CourrielFactory::retardAdmin($r, max(0, $enAttente - 1), $desactive)) === 0) {
                Reservation::whereKey($r->id)->update(['alerte_admin_at' => null]);   // aucun mail admin parti : on réessaiera
                continue;
            }
            $traitees++;
        }

        return $traitees;
    }

    /**
     * Rappel automatique la veille du retour (dans les 24 h avant la date de fin), une seule fois par réservation.
     * Seuls les emprunts d'au moins 24 h sont concernés : un emprunt de quelques heures se rend le jour même.
     */
    public function rappelerEcheances(): int
    {
        $n = 0;
        Reservation::with(['equipement.categorie', 'demandeur'])->where('statut', Reservation::ACCEPTEE)
            ->whereNull('rappel_veille_at')->where('date_fin', '>', now())->where('date_fin', '<=', now()->addDay())->get()
            ->each(function (Reservation $r) use (&$n) {
                if ($r->date_debut->diffInHours($r->date_fin) < 24 || ! $r->demandeur || ! $r->demandeur->actif) {
                    return;
                }
                if (Reservation::whereKey($r->id)->whereNull('rappel_veille_at')->update(['rappel_veille_at' => now()]) === 0) {
                    return;
                }
                Notifier::envoyer(
                    $r->demandeur,
                    "Rappel : {$r->equipement->nom} est à rendre le {$r->date_fin->format('d/m/Y à H:i')}. Besoin de plus de temps ? Demandez une prolongation.",
                    'warning', '/mes-reservations', true, CourrielFactory::rappelEcheance($r)
                );
                $n++;
            });

        return $n;
    }

    /** Un équipement vient de se libérer : on prévient ceux de la liste d'attente (sans jamais bloquer l'action en cours). */
    private function liberer(int $equipementId): void
    {
        try {
            app(ListeAttenteService::class)->verifier($equipementId);
        } catch (\Throwable $e) {
            Log::warning('SupAccess : liste d\'attente non vérifiée — '.$e->getMessage());
        }
    }
}
