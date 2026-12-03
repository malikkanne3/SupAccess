<?php

namespace App\Services;

use App\Models\Attente;
use App\Models\Equipement;
use App\Models\User;
use Carbon\Carbon;
use DomainException;

/** Liste d'attente : « prévenez-moi dès que cet équipement se libère sur cette période ». */
class ListeAttenteService
{
    private const MAX_PAR_UTILISATEUR = 10;

    public function ajouter(User $user, Equipement $e, int $quantite, Carbon $debut, Carbon $fin): Attente
    {
        if ($fin->lte($debut) || $fin->isPast()) {
            throw new DomainException('Choisissez une période à venir, avec une fin postérieure au début.');
        }

        $enAttente = Attente::where('user_id', $user->id)->whereNull('notifie_at')->where('date_fin', '>', now());
        if ((clone $enAttente)->count() >= self::MAX_PAR_UTILISATEUR) {
            throw new DomainException('Vous avez déjà '.self::MAX_PAR_UTILISATEUR.' alertes de disponibilité actives. Supprimez-en une pour en ajouter.');
        }

        // Déjà disponible : inutile d'attendre (le message ne révèle aucun chiffre de stock).
        $enPanne = $e->quantiteEnPanne() >= $e->quantite_totale;
        if (! $enPanne && $e->quantiteDisponible($debut, $fin) >= max(1, $quantite)) {
            throw new DomainException('Cet équipement est disponible sur cette période : vous pouvez le réserver tout de suite.');
        }

        return Attente::updateOrCreate(
            ['user_id' => $user->id, 'equipement_id' => $e->id, 'date_debut' => $debut, 'date_fin' => $fin, 'notifie_at' => null],
            ['quantite' => max(1, $quantite)]
        );
    }

    /** Prévient les demandeurs dont l'équipement s'est libéré. Renvoie le nombre d'alertes envoyées. */
    public function verifier(?int $equipementId = null): int
    {
        Attente::where('date_fin', '<=', now())->whereNull('notifie_at')->delete();   // période dépassée : plus utile

        $envoyees = 0;
        Attente::with(['user', 'equipement'])->whereNull('notifie_at')
            ->when($equipementId, fn ($q) => $q->where('equipement_id', $equipementId))
            ->orderBy('created_at')->get()
            ->each(function (Attente $a) use (&$envoyees) {
                $e = $a->equipement;
                if (! $a->user || ! $a->user->actif || ! $e) {
                    return;
                }
                if ($e->quantiteEnPanne() >= $e->quantite_totale || $e->quantiteDisponible($a->date_debut, $a->date_fin) < $a->quantite) {
                    return;
                }
                // « Réservé » d'abord : deux passages simultanés n'envoient pas deux fois le message.
                if (Attente::whereKey($a->id)->whereNull('notifie_at')->update(['notifie_at' => now()]) === 0) {
                    return;
                }
                Notifier::envoyer(
                    $a->user,
                    "Bonne nouvelle : « {$e->nom} » est de nouveau disponible du {$a->date_debut->format('d/m H:i')} au {$a->date_fin->format('d/m H:i')}. Réservez vite !",
                    'success',
                    '/reservations/nouvelle?equipement='.$e->id.'&debut='.urlencode($a->date_debut->format('Y-m-d\TH:i')).'&fin='.urlencode($a->date_fin->format('Y-m-d\TH:i')).'&quantite='.$a->quantite,
                    true,
                    CourrielFactory::disponibleAttente($a)
                );
                $envoyees++;
            });

        return $envoyees;
    }
}
