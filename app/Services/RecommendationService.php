<?php

namespace App\Services;

use App\Models\Equipement;
use App\Models\Parametre;
use App\Models\Recommandation;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * « IA » d'aide à la décision : elle RECOMMANDE, le gestionnaire DÉCIDE (Recommendation_IA du diagramme).
 * Règles métier + avis d'un modèle Random Forest (dossier ml/, service Python). Si le service est absent, les règles seules s'appliquent.
 */
class RecommendationService
{
    public const LIBELLES = [
        'ACCEPTER' => 'Accepter',
        'REFUSER' => 'Refuser',
        'ALTERNATIVE' => 'Proposer une alternative',
        'ATTENTION' => 'Vigilance',
    ];

    /** Retard (en jours après la date de fin) à partir duquel le compte du demandeur est désactivé automatiquement. */
    public const DELAI_DESACTIVATION_JOURS = 3;

    /** Confiance minimale du modèle pour nuancer une recommandation « Accepter » en « Vigilance ». */
    public const CONFIANCE_MIN = 0.6;

    /** Motifs sans contenu (après normalisation : minuscules, sans accents ni ponctuation) : la demande n'est pas justifiée. */
    public const MOTIFS_VIDES = [
        'rien', 'rien du tout', 'aucun', 'aucune', 'aucun motif', 'pas de motif', 'sans motif', 'non', 'nan', 'nn', 'na', 'n a',
        'null', 'none', 'no', 'test', 'tests', 'azerty', 'qwerty', 'asdf', 'jsp', 'idk', 'bof', 'comme ca', 'juste comme ca',
        'pour rien', 'pour le fun', 'xxx', 'ras',
    ];

    /** Le motif saisi par le demandeur ne dit rien (« rien », « aucun », « xxx », ponctuation seule…). */
    public function motifVide(?string $motif): bool
    {
        $m = mb_strtolower(trim((string) $motif));
        $m = strtr($m, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i',
            'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', "'" => ' ', '’' => ' ']);
        $m = trim(preg_replace('/[^a-z0-9]+/', ' ', $m));

        return $m === ''
            || in_array($m, self::MOTIFS_VIDES, true)
            || preg_match('/^(.)\1*$/u', str_replace(' ', '', $m)) === 1; // « aaaa », « ... », « 111 »
    }

    /** L'IA décide de désactiver le compte : équipement toujours non rendu, délai dépassé, compte de demandeur encore actif. */
    public function doitDesactiver(Reservation $r): bool
    {
        $d = $r->demandeur;

        return $r->statut === Reservation::TERMINEE
            && $d && $d->role === User::DEMANDEUR && $d->actif
            && $r->date_fin->lte(now()->subDays(self::DELAI_DESACTIVATION_JOURS));
    }

    /* ---- Blocage après plusieurs retards (seuil réglé par l'admin dans « Paramètres ») ---- */

    public function seuilBlocage(): int
    {
        return max(0, (int) Parametre::valeur(Parametre::SEUIL_BLOCAGE_RETARDS, 3));
    }

    public function fenetreRetardsJours(): int
    {
        return max(1, (int) Parametre::valeur(Parametre::FENETRE_RETARDS_JOURS, 90));
    }

    /** Retards récents du demandeur (dans la fenêtre réglée par l'admin). */
    public function retardsRecents(int $userId): int
    {
        return $this->retardsDuDemandeur($userId, $this->fenetreRetardsJours());
    }

    public function estBloque(int $userId): bool
    {
        $seuil = $this->seuilBlocage();

        return $seuil > 0 && $this->retardsRecents($userId) >= $seuil;
    }

    /** Analyse pure (n'écrit rien) : règles métier, puis avis du Random Forest s'il est joignable. */
    public function analyser(Reservation $r): array
    {
        $res = $this->analyserParRegles($r);
        $avis = $this->avisModele($r);
        if (! $avis) {
            return $res; // service IA indisponible : les règles seules s'appliquent
        }

        $libelle = ['ACCEPTEE' => 'acceptation', 'REFUSEE' => 'refus', 'ALTERNATIVE' => "proposition d'alternative"][$avis['decision']] ?? $avis['decision'];
        $res['contenu'] .= sprintf(' Avis du modèle (Random Forest) : %s probable, confiance %d %%.', $libelle, round($avis['confiance'] * 100));

        // Les règles dures (stock, blocage) ne sont jamais modifiées : le modèle ne nuance qu'une demande acceptable.
        if ($res['type'] === 'ACCEPTER' && $avis['decision'] !== 'ACCEPTEE' && $avis['confiance'] >= self::CONFIANCE_MIN) {
            $res['type'] = 'ATTENTION';
        }

        return $res;
    }

    /** Caractéristiques de la demande envoyées au modèle (mêmes noms que ml/commun.py). */
    public function caracteristiques(Reservation $r): array
    {
        $e = $r->equipement;
        $creeLe = $r->created_at ?? now();
        $passees = Reservation::where('user_id', $r->user_id)->where('id', '!=', $r->id)
            ->whereIn('statut', [Reservation::TERMINEE, Reservation::RENDUE])->count();

        return [
            'quantite' => (int) $r->quantite,
            'duree_jours' => round($r->date_debut->diffInMinutes($r->date_fin) / 1440, 2),
            'delai_jours' => round(max(0, $creeLe->diffInMinutes($r->date_debut, false)) / 1440, 2),
            'stock_total' => (int) $e->quantite_totale,
            'stock_dispo' => $e->quantiteDisponible($r->date_debut, $r->date_fin, $r->id),
            'retards_90j' => $this->retardsRecents($r->user_id),
            'retards_total' => $this->retardsDuDemandeur($r->user_id),
            'nb_reservations_passees' => $passees,
            'alternative_dispo' => $this->alternative($r) ? 1 : 0,
        ];
    }

    /** Interroge ml/service.py ; retourne null si le service est désactivé, injoignable ou lent (jamais bloquant). */
    private function avisModele(Reservation $r): ?array
    {
        $url = config('services.ml.url');
        if (! $url) {
            return null;
        }
        try {
            $rep = Http::connectTimeout(1)->timeout(2)->post(rtrim($url, '/').'/predire', $this->caracteristiques($r));

            return $rep->successful() && $rep->json('decision') ? $rep->json() : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Règles métier seules : type, contenu, alternative éventuelle. */
    public function analyserParRegles(Reservation $r): array
    {
        if ($this->estBloque($r->user_id)) {
            return [
                'type' => 'REFUSER',
                'contenu' => 'Ce demandeur a atteint le seuil de blocage : '.$this->retardsRecents($r->user_id).' retard(s) sur les '
                    .$this->fenetreRetardsJours().' derniers jours (seuil : '.$this->seuilBlocage().'). Refus recommandé.',
                'alternative_id' => null,
            ];
        }

        if ($this->motifVide($r->motif)) {
            return [
                'type' => 'REFUSER',
                'contenu' => 'Le motif de la demande (« '.trim((string) $r->motif).' ») ne justifie pas l\'emprunt. Refus recommandé : demandez au demandeur de préciser son besoin.',
                'alternative_id' => null,
            ];
        }

        $e = $r->equipement;
        $dispo = $e->quantiteDisponible($r->date_debut, $r->date_fin, $r->id);

        if ($dispo < $r->quantite) {
            $alt = $this->alternative($r);
            if ($alt) {
                return [
                    'type' => 'ALTERNATIVE',
                    'contenu' => "Stock insuffisant sur la période ({$dispo} disponible(s) pour {$r->quantite} demandé(s)). "
                        ."Alternative libre dans la même catégorie : « {$alt['nom']} » ({$alt['disponible']} disponible(s)).",
                    'alternative_id' => $alt['id'],
                ];
            }
            return [
                'type' => 'REFUSER',
                'contenu' => "Stock insuffisant sur la période ({$dispo} disponible(s) pour {$r->quantite} demandé(s)) et aucun équipement équivalent n'est libre. Refus recommandé.",
                'alternative_id' => null,
            ];
        }

        $retards = $this->retardsDuDemandeur($r->user_id);
        if ($retards >= 1) {
            return [
                'type' => 'ATTENTION',
                'contenu' => "Disponible, mais ce demandeur cumule {$retards} retour(s) tardif(s) (plus de 24 h). Accepter avec vigilance ou lui rappeler les règles.",
                'alternative_id' => null,
            ];
        }

        $notes = ['Équipement disponible sur toute la période', 'limite de réservations respectée', 'aucun retard enregistré pour ce demandeur'];
        if ($dispo - $r->quantite === 0) {
            $notes[] = "attention : c'est le dernier stock disponible sur cette période";
        }
        $max = (int) Parametre::valeur(Parametre::DUREE_MAX_JOURS, 7);
        if ($max > 0 && $r->date_debut->diffInMinutes($r->date_fin) > 0.8 * $max * 1440) {
            $notes[] = 'durée proche du maximum autorisé';
        }

        return ['type' => 'ACCEPTER', 'contenu' => ucfirst(implode(', ', $notes)).'.', 'alternative_id' => null];
    }

    /** Enregistre la recommandation courante (non décidée) pour la réservation. */
    public function enregistrer(Reservation $r): Recommandation
    {
        $a = $this->analyser($r);
        Recommandation::where('reservation_id', $r->id)->whereNull('decision_gestionnaire')->delete();

        return Recommandation::create([
            'reservation_id' => $r->id,
            'type' => $a['type'],
            'contenu' => $a['contenu'],
        ]);
    }

    /** Trace la décision du gestionnaire face à la recommandation. */
    public function decision(Reservation $r, string $decision): void
    {
        $reco = Recommandation::where('reservation_id', $r->id)->whereNull('decision_gestionnaire')->latest('id')->first();
        $reco?->update(['decision_gestionnaire' => $decision]);
    }

    public function alternative(Reservation $r): ?array
    {
        $e = $r->equipement;
        if (! $e->categorie_id) {
            return null;
        }
        $candidats = Equipement::where('categorie_id', $e->categorie_id)->where('id', '!=', $e->id)->orderBy('nom')->get();
        foreach ($candidats as $c) {
            $d = $c->quantiteDisponible($r->date_debut, $r->date_fin);
            if ($d >= $r->quantite) {
                return ['id' => $c->id, 'nom' => $c->nom, 'disponible' => $d];
            }
        }
        return null;
    }

    public function retardsDuDemandeur(int $userId, ?int $jours = null): int
    {
        return Reservation::where('user_id', $userId)->whereIn('statut', [Reservation::TERMINEE, Reservation::RENDUE])
            ->when($jours, fn ($q) => $q->where('date_fin', '>=', now()->subDays($jours)))->get()
            ->filter(function (Reservation $x) {
                $reference = $x->statut === Reservation::RENDUE ? $x->rendu_at : now();
                return $reference && $x->date_fin->diffInHours($reference, false) > 24;
            })->count();
    }
}
