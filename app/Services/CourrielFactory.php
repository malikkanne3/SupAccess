<?php

namespace App\Services;

use App\Models\Attente;
use App\Models\Equipement;
use App\Models\Prolongation;
use App\Models\Reservation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Contenu de chaque e-mail de SupAccess. Aucune requête ici : tout ce qu'il faut est passé en paramètre,
 * ce qui permet aussi de prévisualiser les mails (php artisan mails:apercu).
 * Chaque méthode renvoie un tableau lu par resources/views/emails/supaccess.blade.php.
 */
class CourrielFactory
{
    private const TONS_IA = ['ACCEPTER' => 'green', 'REFUSER' => 'red', 'ALTERNATIVE' => 'purple', 'ATTENTION' => 'gold'];

    /* ------------------------------------------------------------------ Outils */

    /** « vendredi 20 novembre 2026, 17h30 » : pour les phrases. */
    private static function date(Carbon $d): string
    {
        return $d->copy()->locale('fr')->translatedFormat('l j F Y, H\hi');
    }

    /** Même date avec une majuscule : pour les tableaux. */
    private static function dateMaj(Carbon $d): string
    {
        return ucfirst(self::date($d));
    }

    private static function duree(Carbon $a, Carbon $b): string
    {
        $minutes = (int) floor(abs($a->diffInMinutes($b)));
        $j = intdiv($minutes, 1440);
        $h = intdiv($minutes % 1440, 60);
        $m = $minutes % 60;

        $parts = [];
        if ($j > 0) {
            $parts[] = $j.' jour'.($j > 1 ? 's' : '');
        }
        if ($h > 0) {
            $parts[] = $h.' h';
        }
        if ($m > 0 && $j === 0) {
            $parts[] = $m.' min';
        }

        return $parts ? implode(' ', $parts) : 'moins d\'une minute';
    }

    private static function ref(Reservation $r): string
    {
        return 'RES-'.str_pad((string) $r->id, 5, '0', STR_PAD_LEFT);
    }

    private static function prenom(User $u): string
    {
        return explode(' ', trim($u->name))[0] ?? $u->name;
    }

    /** Lignes « détails » d'une réservation, communes à presque tous les mails. */
    private static function lignes(Reservation $r, bool $motif = true): array
    {
        $e = $r->equipement;
        $lignes = [
            ['Référence', self::ref($r)],
            ['Équipement', $e->nom, $e->vignetteChemin()],
            ['Catégorie', $e->categorie?->nom ?? 'Non classé'],
            ['Quantité', (string) $r->quantite],
            ['Début de la période', self::dateMaj($r->date_debut)],
            ['Fin de la période', self::dateMaj($r->date_fin)],
            ['Durée', self::duree($r->date_debut, $r->date_fin)],
        ];
        if ($motif && $r->motif) {
            $lignes[] = ['Motif de la demande', $r->motif];
        }

        return $lignes;
    }

    /* ------------------------------------------------------------------ Demandeur */

    /** Après la création du compte. */
    public static function bienvenue(User $u, int $limite, int $dureeMax): array
    {
        $regles = [];
        if ($limite > 0) {
            $regles[] = "Vous pouvez avoir {$limite} réservation(s) active(s) en même temps.";
        }
        if ($dureeMax > 0) {
            $regles[] = "Un emprunt dure {$dureeMax} jour(s) au maximum.";
        }
        $regles[] = 'Retard : chaque jour de retard est facturé '.Amende::format(Amende::parJourRetard()).'. Matériel endommagé : amende de '.Amende::format(Amende::dommage()).'.';
        $regles[] = 'Une demande en attente peut être modifiée ou annulée tant que le gestionnaire ne l\'a pas traitée.';
        $regles[] = 'SupAccess vérifie la disponibilité pour vous : une même unité ne peut jamais être réservée deux fois sur la même période.';
        $regles[] = 'Un équipement non rendu à la date de fin déclenche des rappels ; après 3 jours de retard, votre compte est désactivé automatiquement et l\'administration est alertée.';

        return [
            'objet' => 'Bienvenue sur SupAccess, '.self::prenom($u).' !',
            'preheader' => 'Votre compte est prêt : parcourez le catalogue et faites votre première réservation.',
            'etiquette' => 'Bienvenue',
            'titre' => 'Votre compte est prêt',
            'badge' => ['texte' => 'Compte activé', 'ton' => 'green'],
            'intro' => [
                'Votre compte SupAccess vient d\'être créé. Vous pouvez dès maintenant parcourir le catalogue d\'équipements de SUPDECO Dakar et réserver le matériel dont vous avez besoin pour vos cours, vos projets et vos événements.',
                'Voici l\'essentiel pour bien démarrer.',
            ],
            'sections' => [
                ['titre' => 'Votre compte', 'lignes' => [
                    ['Nom', $u->name],
                    ['Adresse e-mail', $u->email],
                    ['Service / filière', $u->service ?: 'Non renseigné'],
                    ['Profil', 'Demandeur'],
                    ['Créé le', self::dateMaj($u->created_at ?? now())],
                ]],
                ['titre' => 'Comment ça marche', 'type' => 'etapes', 'etapes' => [
                    ['Choisissez un équipement', 'Parcourez le catalogue et sélectionnez le matériel qui vous convient.'],
                    ['Envoyez votre demande', 'Indiquez la quantité, les dates de début et de fin, et le motif de l\'emprunt.'],
                    ['Attendez la décision', 'Le gestionnaire examine votre demande. Vous êtes prévenu par e-mail et dans l\'application : acceptation, refus, ou proposition d\'un autre équipement.'],
                    ['Récupérez puis rendez le matériel', 'Récupérez l\'équipement auprès du gestionnaire au début de la période et rapportez-le à la fin. Il compte dans votre limite tant qu\'il n\'est pas marqué comme rendu.'],
                ]],
                ['titre' => 'Les règles à connaître', 'type' => 'puces', 'puces' => $regles],
            ],
            'cta' => ['texte' => 'Parcourir les équipements', 'url' => url('/equipements')],
            'note' => 'Astuce : retrouvez vos réservations, votre calendrier et vos notifications depuis le menu de l\'application.',
        ];
    }

    /** Le demandeur vient de déposer une demande. */
    public static function demandeEnregistree(Reservation $r, int $actives, int $limite): array
    {
        $e = $r->equipement;

        return [
            'objet' => "Demande enregistrée : {$e->nom} (".self::ref($r).')',
            'preheader' => "Votre demande pour {$e->nom} est transmise au gestionnaire.",
            'etiquette' => 'Demande enregistrée',
            'titre' => 'Nous avons bien reçu votre demande',
            'badge' => ['texte' => 'En attente de validation', 'ton' => 'gold'],
            'intro' => [
                "Votre demande de réservation pour « {$e->nom} » a été enregistrée le ".self::date($r->created_at ?? now()).'. Elle est transmise au gestionnaire du matériel, qui l\'examinera prochainement.',
            ],
            'sections' => [
                ['titre' => 'Récapitulatif de votre demande', 'lignes' => self::lignes($r)],
                ['titre' => 'Et maintenant ?', 'type' => 'etapes', 'etapes' => [
                    ['Examen par le gestionnaire', 'Il vérifie la disponibilité du matériel sur la période demandée.'],
                    ['Décision', 'Vous recevez un e-mail dès qu\'il accepte, refuse ou vous propose un autre équipement.'],
                    ['Récupération du matériel', 'Si la demande est acceptée, présentez-vous auprès du gestionnaire au début de la période.'],
                ]],
            ],
            'cta' => ['texte' => 'Suivre ma demande', 'url' => url('/mes-reservations')],
            'note' => 'Vous pouvez modifier ou annuler cette demande depuis « Mes réservations » tant qu\'elle n\'a pas été traitée.'
                .($limite > 0 ? " Réservations actives : {$actives} sur {$limite} (cette demande comprise)." : ''),
        ];
    }

    /** Réservation acceptée. */
    public static function acceptee(Reservation $r, ?User $g): array
    {
        $e = $r->equipement;
        $par = $g ? $g->name : 'Le gestionnaire';

        return [
            'objet' => "Réservation acceptée : {$e->nom}",
            'preheader' => "Bonne nouvelle : {$e->nom} est réservé pour vous.",
            'etiquette' => 'Réservation acceptée',
            'titre' => 'Bonne nouvelle, votre demande est acceptée',
            'badge' => ['texte' => 'Acceptée', 'ton' => 'green'],
            'intro' => [
                "{$par} a accepté votre réservation de « {$e->nom} » ×{$r->quantite}, du ".self::date($r->date_debut).' au '.self::date($r->date_fin).'.',
            ],
            'alerte' => [
                'ton' => 'green',
                'titre' => 'Le matériel est réservé pour vous',
                'texte' => 'Présentez-vous auprès du gestionnaire au début de la période pour récupérer l\'équipement.',
            ],
            'sections' => [
                ['titre' => 'Détails de la réservation', 'lignes' => array_merge(self::lignes($r), [['Traitée par', $par]])],
                ['titre' => 'À retenir', 'type' => 'puces', 'puces' => [
                    'Récupérez l\'équipement auprès du gestionnaire à partir du '.self::date($r->date_debut).'.',
                    'Prenez-en soin et signalez immédiatement tout problème au gestionnaire.',
                    'Rapportez-le au plus tard le '.self::date($r->date_fin).' : à cette date la réservation passe automatiquement en « Terminée » et vous recevez un rappel.',
                    'Tant que le gestionnaire ne l\'a pas marqué comme rendu, l\'équipement compte dans votre limite de réservations actives.',
                    'Vous pouvez annuler cette réservation depuis « Mes réservations » tant que la période n\'a pas commencé.',
                ]],
            ],
            'cta' => ['texte' => 'Voir ma réservation', 'url' => url('/mes-reservations')],
        ];
    }

    /** Demande refusée, ou réservation déjà acceptée puis annulée par le gestionnaire. */
    public static function refusee(Reservation $r, ?User $g, string $raison, bool $annulation = false): array
    {
        $e = $r->equipement;
        $par = $g ? $g->name : 'Le gestionnaire';

        return [
            'objet' => ($annulation ? 'Réservation annulée' : 'Demande refusée')." : {$e->nom}",
            'preheader' => "Motif : {$raison}",
            'etiquette' => $annulation ? 'Réservation annulée' : 'Demande refusée',
            'titre' => $annulation ? 'Votre réservation a été annulée' : 'Votre demande n\'a pas pu être acceptée',
            'badge' => ['texte' => $annulation ? 'Annulée' : 'Refusée', 'ton' => 'red'],
            'intro' => [
                $annulation
                    ? "{$par} a dû annuler votre réservation de « {$e->nom} » ×{$r->quantite}, qui avait pourtant été acceptée."
                    : "{$par} n'a pas pu donner suite à votre demande de réservation de « {$e->nom} » ×{$r->quantite}.",
            ],
            'alerte' => ['ton' => 'red', 'titre' => 'Motif communiqué par le gestionnaire', 'texte' => $raison],
            'sections' => [
                ['titre' => 'Rappel de la demande', 'lignes' => self::lignes($r)],
                ['titre' => 'Et maintenant ?', 'type' => 'puces', 'puces' => [
                    'Vous pouvez déposer une nouvelle demande pour d\'autres dates ou une quantité différente.',
                    'Un équipement équivalent est peut-être disponible : consultez le catalogue.',
                    'Cette réservation ne compte plus dans votre limite de réservations actives.',
                    'Pour toute question, rapprochez-vous du gestionnaire du matériel.',
                ]],
            ],
            'cta' => ['texte' => 'Parcourir les équipements', 'url' => url('/equipements')],
        ];
    }

    /** Le gestionnaire propose un autre équipement. */
    public static function alternative(Reservation $r, Equipement $alt, ?User $g): array
    {
        $e = $r->equipement;
        $par = $g ? $g->name : 'Le gestionnaire';
        $lignes = [
            ['Référence', self::ref($r)],
            ['Équipement demandé', $e->nom, $e->vignetteChemin()],
            ['Équipement proposé', $alt->nom, $alt->vignetteChemin()],
            ['Catégorie proposée', $alt->categorie?->nom ?? 'Non classé'],
            ['Quantité', (string) $r->quantite],
            ['Début de la période', self::dateMaj($r->date_debut)],
            ['Fin de la période', self::dateMaj($r->date_fin)],
            ['Proposé par', $par],
        ];
        if ($alt->description) {
            $lignes[] = ['À propos de l\'alternative', mb_strimwidth($alt->description, 0, 220, '…')];
        }

        return [
            'objet' => "Une alternative vous est proposée : {$alt->nom}",
            'preheader' => "{$par} vous propose « {$alt->nom} » à la place de « {$e->nom} ». Votre réponse est attendue.",
            'etiquette' => 'Alternative proposée',
            'titre' => 'Un autre équipement vous est proposé',
            'badge' => ['texte' => 'Votre réponse est attendue', 'ton' => 'purple'],
            'intro' => [
                "{$par} vous propose « {$alt->nom} » à la place de « {$e->nom} » pour votre réservation, sur les mêmes dates.",
                'Vous restez libre d\'accepter ou de refuser cette proposition.',
            ],
            'alerte' => [
                'ton' => 'amber',
                'titre' => 'Répondez avant la fin de la période',
                'texte' => 'Sans réponse de votre part, la demande expirera automatiquement le '.self::date($r->date_fin).'.',
            ],
            'sections' => [
                ['titre' => 'Votre réservation et la proposition', 'lignes' => $lignes],
                ['titre' => 'Comment répondre ?', 'type' => 'etapes', 'etapes' => [
                    ['Ouvrez « Mes réservations »', 'Cette réservation y est signalée avec la proposition du gestionnaire.'],
                    ['Acceptez', "La réservation est confirmée avec « {$alt->nom} »."],
                    ['Ou refusez', 'La réservation est alors annulée ; vous pourrez faire une nouvelle demande.'],
                ]],
            ],
            'cta' => ['texte' => 'Répondre à la proposition', 'url' => url('/mes-reservations')],
        ];
    }

    /**
     * Panne qui touche une réservation acceptée. Le demandeur ne voit jamais les pannes ni les stocks :
     * le mail parle d'« incident technique » sans détail.
     */
    public static function panneDemandeur(Reservation $r): array
    {
        $e = $r->equipement;

        return [
            'objet' => "Important : votre réservation de {$e->nom} est impactée",
            'preheader' => 'Un incident technique touche le matériel que vous avez réservé.',
            'etiquette' => 'Réservation impactée',
            'titre' => 'Un incident touche votre réservation',
            'badge' => ['texte' => 'Traitement en cours par le gestionnaire', 'ton' => 'amber'],
            'intro' => [
                "Un incident technique est survenu sur le matériel que vous avez réservé (« {$e->nom} »). Il se peut qu'il ne soit plus disponible dans la quantité prévue sur votre période.",
                'Le gestionnaire est prévenu et va traiter votre réservation.',
            ],
            'alerte' => [
                'ton' => 'amber',
                'titre' => 'Ce qui peut se passer',
                'texte' => 'Le gestionnaire peut vous proposer un autre équipement (vous recevrez alors un e-mail et pourrez accepter ou refuser), ou, à défaut, annuler la réservation en vous indiquant le motif.',
            ],
            'sections' => [
                ['titre' => 'Votre réservation', 'lignes' => self::lignes($r)],
                ['titre' => 'Ce que vous devez faire', 'type' => 'puces', 'puces' => [
                    'Aucune démarche urgente : vous serez prévenu(e) de la décision par e-mail.',
                    'Surveillez vos notifications dans SupAccess.',
                    'Avant de venir récupérer le matériel, vérifiez l\'état de votre réservation dans « Mes réservations ».',
                ]],
            ],
            'cta' => ['texte' => 'Voir ma réservation', 'url' => url('/mes-reservations')],
        ];
    }

    /** La période est terminée : il faut rendre le matériel. */
    public static function rappelRetour(Reservation $r): array
    {
        $e = $r->equipement;

        return [
            'objet' => "Il est temps de rendre : {$e->nom}",
            'preheader' => "Votre réservation de {$e->nom} est terminée : merci de rapporter le matériel.",
            'etiquette' => 'Retour du matériel',
            'titre' => 'Votre période de réservation est terminée',
            'badge' => ['texte' => 'À rendre au gestionnaire', 'ton' => 'amber'],
            'intro' => [
                "Votre réservation de « {$e->nom} » ×{$r->quantite} s'est terminée le ".self::date($r->date_fin).'. Merci de rapporter l\'équipement au gestionnaire du matériel, qui le marquera comme rendu.',
            ],
            'alerte' => [
                'ton' => 'amber',
                'titre' => 'Pourquoi rapporter le matériel rapidement ?',
                'texte' => 'Tant que l\'équipement n\'est pas marqué comme rendu, il continue de compter dans votre limite de réservations actives et reste indisponible pour les autres étudiants. Après 3 jours sans retour, votre compte est automatiquement désactivé et l\'administration est alertée.',
            ],
            'sections' => [
                ['titre' => 'Matériel à rendre', 'lignes' => self::lignes($r, false)],
                ['titre' => 'Comment rendre le matériel', 'type' => 'etapes', 'etapes' => [
                    ['Rassemblez tout', 'Équipement, câbles, chargeurs, housses et autres accessoires remis avec lui.'],
                    ['Rapportez-le au gestionnaire', 'Présentez-vous auprès du gestionnaire du matériel.'],
                    ['Retour enregistré', 'Le gestionnaire vérifie l\'équipement et le marque comme rendu ; vous en êtes informé dans l\'application.'],
                ]],
            ],
            'cta' => ['texte' => 'Voir mes réservations', 'url' => url('/mes-reservations')],
        ];
    }

    /** Relance du gestionnaire pour un équipement non rendu. */
    public static function relance(Reservation $r, ?User $g): array
    {
        $e = $r->equipement;
        $par = $g ? $g->name : 'Le gestionnaire';
        $retard = self::duree($r->date_fin, now());

        return [
            'objet' => "Rappel : {$e->nom} n'a pas encore été rendu",
            'preheader' => "Retard de {$retard} : merci de rapporter {$e->nom} au gestionnaire.",
            'etiquette' => 'Relance du gestionnaire',
            'titre' => 'Merci de rapporter le matériel',
            'badge' => ['texte' => "Retard de {$retard}", 'ton' => 'red'],
            'intro' => [
                "{$par} vous relance : « {$e->nom} » ×{$r->quantite} devait être rendu le ".self::date($r->date_fin)." et n'a pas encore été enregistré comme rendu. Le retard est actuellement de {$retard}.",
            ],
            'alerte' => [
                'ton' => 'red',
                'titre' => 'Retour attendu dès que possible',
                'texte' => 'Merci de rapporter l\'équipement au gestionnaire sans tarder. Si vous l\'avez déjà rendu, rapprochez-vous du gestionnaire pour qu\'il enregistre le retour.',
            ],
            'sections' => [
                ['titre' => 'Matériel concerné', 'lignes' => array_merge(self::lignes($r, false), [['Relance envoyée par', $par]])],
                ['titre' => 'Conséquences d\'un retard', 'type' => 'puces', 'puces' => [
                    'L\'équipement compte toujours dans votre limite de réservations actives : vous ne pourrez peut-être pas faire de nouvelle demande.',
                    'Chaque jour de retard est facturé '.Amende::format(Amende::parJourRetard()).' : l\'amende est calculée au retour du matériel.',
                    'Un retour tardif est pris en compte par l\'IA d\'aide à la décision lors de vos prochaines demandes.',
                    'Après 3 jours de retard, votre compte est désactivé automatiquement et l\'administration est alertée.',
                ]],
            ],
            'cta' => ['texte' => 'Voir mes réservations', 'url' => url('/mes-reservations')],
        ];
    }

    /** Compte désactivé automatiquement par l'IA après 3 jours de retard. */
    public static function compteDesactive(Reservation $r): array
    {
        $e = $r->equipement;
        $retard = self::duree($r->date_fin, now());

        return [
            'objet' => 'Votre compte SupAccess a été désactivé',
            'preheader' => "{$e->nom} n'a pas été rendu depuis {$retard} : votre compte est désactivé.",
            'etiquette' => 'Compte désactivé',
            'titre' => 'Votre compte a été désactivé',
            'badge' => ['texte' => 'Compte désactivé', 'ton' => 'red'],
            'intro' => [
                "« {$e->nom} » ×{$r->quantite}, réservé jusqu'au ".self::date($r->date_fin).", n'a pas été rendu depuis {$retard}.",
                'Conformément aux règles de SupAccess, le système d\'aide à la décision (IA) a désactivé automatiquement votre compte après 3 jours de retard.',
            ],
            'alerte' => [
                'ton' => 'red',
                'titre' => 'Pour retrouver l\'accès à votre compte',
                'texte' => 'Rapportez l\'équipement au gestionnaire, puis contactez la direction pour demander la réactivation de votre compte.',
            ],
            'sections' => [
                ['titre' => 'Matériel non rendu', 'lignes' => array_merge(self::lignes($r, false), [['Retard', $retard]])],
                ['titre' => 'Ce que cela change', 'type' => 'puces', 'puces' => [
                    'Vous ne pouvez plus vous connecter à SupAccess ni déposer de demande.',
                    'Rendre le matériel et réactiver le compte sont deux étapes distinctes : la réactivation est décidée par la direction.',
                ]],
            ],
            'note' => 'Si vous pensez qu\'il s\'agit d\'une erreur (matériel déjà rendu), contactez le gestionnaire ou la direction.',
        ];
    }

    /* ------------------------------------------------------------------ Gestionnaire */

    /**
     * Nouvelle demande, avec la recommandation de l'IA.
     *
     * @param  array  $ia  résultat de RecommendationService::analyser() (type, contenu, alternative_id)
     * @param  array  $historique  ['total' => int, 'rendues' => int, 'retards' => int]
     */
    public static function nouvelleDemande(Reservation $r, array $ia, ?string $alternativeNom, int $dispo, int $stockTotal, array $historique): array
    {
        $e = $r->equipement;
        $d = $r->demandeur;
        $libelle = RecommendationService::LIBELLES[$ia['type']] ?? $ia['type'];

        return [
            'objet' => "Nouvelle demande : {$e->nom} ×{$r->quantite} — {$d->name} (IA : {$libelle})",
            'preheader' => "{$d->name} souhaite réserver {$e->nom}. Recommandation de l'IA : {$libelle}.",
            'etiquette' => 'Nouvelle demande à traiter',
            'titre' => "{$d->name} souhaite réserver {$e->nom}",
            'badge' => ['texte' => 'En attente de votre décision', 'ton' => 'gold'],
            'intro' => [
                'Une nouvelle demande vient d\'être déposée et attend votre décision. Vous trouverez ci-dessous tous les éléments pour la traiter, ainsi que la recommandation de l\'IA.',
            ],
            'ia' => [
                'ton' => self::TONS_IA[$ia['type']] ?? 'blue',
                'libelle' => $libelle,
                'contenu' => $ia['contenu'],
                'alternative' => $alternativeNom,
                'analyse' => [
                    ['Disponibilité sur la période', "{$dispo} sur {$stockTotal} unité(s)"],
                    ['Quantité demandée', (string) $r->quantite],
                    ['Historique du demandeur', "{$historique['total']} réservation(s), {$historique['rendues']} rendue(s)"],
                    ['Retours tardifs', (string) $historique['retards']],
                ],
            ],
            'sections' => [
                ['titre' => 'Le demandeur', 'lignes' => [
                    ['Nom', $d->name],
                    ['Adresse e-mail', $d->email],
                    ['Service / filière', $d->service ?: 'Non renseigné'],
                ]],
                ['titre' => 'La demande', 'lignes' => array_merge(self::lignes($r), [['Reçue le', self::dateMaj($r->created_at ?? now())]])],
                ['titre' => 'Vos options', 'type' => 'puces', 'puces' => [
                    'Accepter : le matériel est réservé pour la période et le demandeur est prévenu.',
                    'Refuser : indiquez un motif, il sera communiqué au demandeur.',
                    'Proposer une alternative : un autre équipement libre sur la période, que le demandeur confirme ou refuse.',
                ]],
            ],
            'cta' => ['texte' => 'Traiter la demande', 'url' => url('/demandes')],
            'note' => 'Les demandes en attente sont classées de la plus ancienne à la plus récente dans la page « Demandes ».',
        ];
    }

    /**
     * Panne déclarée avec des réservations acceptées impactées.
     *
     * @param  Collection<int, Reservation>  $impactees
     */
    public static function panneGestionnaire(Equipement $e, int $quantite, string $description, Collection $impactees, int $recentes): array
    {
        $lignesImpact = $impactees->take(10)->map(fn (Reservation $r) => [
            $r->demandeur->name.($r->demandeur->service ? " ({$r->demandeur->service})" : ''),
            "×{$r->quantite}, du ".self::date($r->date_debut).' au '.self::date($r->date_fin),
            $r->equipement->vignetteChemin(),
        ])->values()->all();
        if ($impactees->count() > 10) {
            $lignesImpact[] = ['Et aussi', ($impactees->count() - 10).' autre(s) réservation(s)'];
        }

        $mail = [
            'objet' => "Panne sur {$e->nom} : {$impactees->count()} réservation(s) impactée(s)",
            'preheader' => 'Des réservations acceptées ne sont plus couvertes par le stock : à traiter.',
            'etiquette' => 'Panne déclarée',
            'titre' => "Panne sur {$e->nom}",
            'badge' => ['texte' => "{$impactees->count()} réservation(s) à traiter", 'ton' => 'red'],
            'intro' => [
                'Une panne vient d\'être déclarée. Le stock disponible ne couvre plus certaines réservations déjà acceptées : le demandeur concerné a été prévenu qu\'un traitement est en cours.',
            ],
            'sections' => [
                ['titre' => 'La panne', 'lignes' => [
                    ['Équipement', $e->nom, $e->vignetteChemin()],
                    ['Unités en panne', (string) $quantite],
                    ['Description', $description],
                    ['Stock total', (string) $e->quantite_totale],
                ]],
                ['titre' => 'Réservations impactées', 'lignes' => $lignesImpact],
                ['titre' => 'Que faire ?', 'type' => 'puces', 'puces' => [
                    'Proposer un autre équipement libre sur la même période (le demandeur confirme ou refuse).',
                    'Ou annuler la réservation en indiquant un motif.',
                    'Marquer la panne comme résolue dès que l\'équipement est réparé : le stock redevient disponible.',
                ]],
            ],
            'cta' => ['texte' => 'Traiter les réservations impactées', 'url' => url('/demandes?vue=cours')],
        ];

        if ($recentes >= 3) {
            $mail['alerte'] = [
                'ton' => 'amber',
                'titre' => 'Panne récurrente',
                'texte' => "« {$e->nom} » est tombé en panne {$recentes} fois en 60 jours. Envisagez un remplacement.",
            ];
        }

        return $mail;
    }

    /* ------------------------------------------------------------------ Administrateur */

    /** Équipement non rendu 3 jours après la fin de la réservation. */
    public static function retardAdmin(Reservation $r, int $autresRetards, bool $desactiveAuto = false): array
    {
        $e = $r->equipement;
        $d = $r->demandeur;
        $retard = self::duree($r->date_fin, now());

        return [
            'objet' => "Alerte retard : {$e->nom} non rendu depuis {$retard}",
            'preheader' => "{$d->name} n'a pas rendu {$e->nom} (retard de {$retard}).",
            'etiquette' => 'Alerte administration',
            'titre' => 'Un équipement n\'a pas été rendu après 3 jours',
            'badge' => ['texte' => "Retard de {$retard}", 'ton' => 'red'],
            'intro' => [
                "{$d->name} n'a toujours pas rendu « {$e->nom} » ×{$r->quantite}, alors que la réservation s'est terminée le ".self::date($r->date_fin).'. Le retard dépasse désormais 3 jours.',
            ],
            'sections' => [
                ['titre' => 'Le demandeur', 'lignes' => [
                    ['Nom', $d->name],
                    ['Adresse e-mail', $d->email],
                    ['Service / filière', $d->service ?: 'Non renseigné'],
                    ['Compte', $desactiveAuto ? 'Désactivé automatiquement par l\'IA' : ($d->actif ? 'Actif' : 'Désactivé')],
                ]],
                ['titre' => 'La réservation en retard', 'lignes' => array_merge(self::lignes($r, false), [
                    ['Retard', $retard],
                    ['Gestionnaire en charge', $r->gestionnaire?->name ?? 'Non renseigné'],
                ])],
                ['titre' => 'Contexte', 'lignes' => [
                    ['Autres retours en attente', (string) $autresRetards],
                ]],
                ['titre' => 'Actions possibles', 'type' => 'puces', 'puces' => [
                    "Contacter le demandeur à l'adresse {$d->email}.",
                    'Demander au gestionnaire de relancer le demandeur depuis la page « Demandes », vue « Retours attendus ».',
                    ($desactiveAuto || ! $d->actif)
                        ? 'Réactiver le compte depuis « Utilisateurs » une fois le matériel rendu.'
                        : 'Désactiver le compte depuis « Utilisateurs » si la situation l\'exige.',
                ]],
            ],
            'cta' => ['texte' => 'Gérer les utilisateurs', 'url' => url('/admin/utilisateurs')],
            'note' => 'Cette alerte n\'est envoyée qu\'une seule fois par réservation.',
        ] + ($desactiveAuto ? ['alerte' => [
            'ton' => 'red',
            'titre' => 'Compte désactivé automatiquement',
            'texte' => "L'IA a désactivé le compte de {$d->name} : l'équipement n'est pas rendu après 3 jours. Le demandeur en a été informé par e-mail. La réactivation reste votre décision, depuis la page « Utilisateurs ».",
        ]] : []);
    }

    /* ------------------------------------------------------------------ Retour du matériel, sécurité du compte */

    /** Le gestionnaire vient d'enregistrer le retour : le demandeur en est prévenu (état constaté et amende éventuelle). */
    public static function retourEnregistre(Reservation $r, array $amende): array
    {
        $e = $r->equipement;
        $etats = ['BON' => 'Bon état', 'ABIME' => 'Abîmé', 'EN_PANNE' => 'En panne'];
        $etat = $etats[$r->etat_retour] ?? 'Bon état';
        $sections = [
            ['titre' => 'Votre réservation', 'lignes' => array_merge(self::lignes($r, false), [
                ['Retour enregistré le', self::dateMaj($r->rendu_at ?? now())],
                ['État constaté', $etat.($r->note_retour ? ' — '.$r->note_retour : '')],
            ])],
        ];
        $mail = [
            'objet' => "Retour enregistré : {$e->nom} (".self::ref($r).')',
            'preheader' => $amende['total'] > 0 ? 'Une amende de '.Amende::format($amende['total']).' est associée à ce retour.' : 'Merci d\'avoir rapporté le matériel.',
            'etiquette' => 'Retour enregistré',
            'titre' => 'Votre retour est enregistré',
            'badge' => $amende['total'] > 0 ? ['texte' => 'Amende à régler', 'ton' => 'red'] : ['texte' => 'Matériel rendu', 'ton' => 'green'],
            'intro' => ['Le gestionnaire a enregistré le retour de « '.$e->nom.' » ×'.$r->quantite.'. Merci d\'avoir rapporté le matériel.'],
        ];
        if ($amende['total'] > 0) {
            $detail = [];
            if ($amende['jours'] > 0) {
                $detail[] = ['Retard', $amende['jours'].' jour(s) × '.Amende::format(Amende::parJourRetard()).' = '.Amende::format($amende['retard'])];
            }
            if ($amende['dommage'] > 0) {
                $detail[] = ['Matériel endommagé', Amende::format($amende['dommage'])];
            }
            $detail[] = ['Total à régler', Amende::format($amende['total'])];
            $mail['alerte'] = ['ton' => 'red', 'titre' => 'Amende : '.Amende::format($amende['total']), 'texte' => 'Rapprochez-vous du gestionnaire pour régler cette amende.'];
            $sections[] = ['titre' => 'Détail de l\'amende', 'lignes' => $detail];
        } else {
            $mail['alerte'] = ['ton' => 'green', 'titre' => 'Aucune amende', 'texte' => 'Le matériel est revenu à temps et en bon état.'];
        }
        $mail['sections'] = $sections;
        $mail['cta'] = ['texte' => 'Voir mes réservations', 'url' => url('/mes-reservations')];

        return $mail;
    }

    /** Compte bloqué après 5 échecs de connexion : le lien de réinitialisation le débloque. */
    public static function compteBloque(User $u, string $lien, int $minutes): array
    {
        return [
            'objet' => 'Votre compte SupAccess est bloqué',
            'preheader' => 'Trop de tentatives de connexion : réinitialisez votre mot de passe pour le débloquer.',
            'etiquette' => 'Compte bloqué',
            'titre' => 'Votre compte est bloqué',
            'badge' => ['texte' => 'Compte bloqué', 'ton' => 'red'],
            'intro' => [
                'Bonjour '.self::prenom($u).', 5 tentatives de connexion avec un mauvais mot de passe ont été enregistrées sur votre compte : par sécurité, il a été bloqué.',
                'Pour le débloquer, choisissez un nouveau mot de passe avec le bouton ci-dessous (lien valable '.$minutes.' minutes).',
            ],
            'alerte' => ['ton' => 'amber', 'titre' => 'Ce n\'était pas vous ?', 'texte' => 'Quelqu\'un a peut-être essayé d\'entrer dans votre compte. Choisissez un mot de passe que vous n\'utilisez nulle part ailleurs.'],
            'cta' => ['texte' => 'Débloquer mon compte', 'url' => $lien],
            'note' => 'Une fois le nouveau mot de passe enregistré, vous pourrez vous reconnecter normalement.',
        ];
    }

    /** Une seule session par compte : une nouvelle connexion a fermé la précédente. */
    public static function nouvelleConnexion(User $u, string $ip, string $appareil): array
    {
        return [
            'objet' => 'Nouvelle connexion à votre compte SupAccess',
            'preheader' => 'Votre session précédente a été fermée.',
            'etiquette' => 'Activité sur votre compte',
            'titre' => 'Votre compte vient d\'être ouvert ailleurs',
            'badge' => ['texte' => 'Session remplacée', 'ton' => 'gold'],
            'intro' => [
                'Bonjour '.self::prenom($u).', votre compte vient d\'être connecté depuis un autre appareil. Un compte ne peut avoir qu\'une seule session active : la précédente a été fermée.',
            ],
            'sections' => [['titre' => 'Cette connexion', 'lignes' => [
                ['Date', self::dateMaj(now())], ['Appareil', $appareil], ['Adresse IP', $ip],
            ]]],
            'alerte' => ['ton' => 'red', 'titre' => 'Ce n\'est pas vous ?', 'texte' => 'Changez immédiatement votre mot de passe : quelqu\'un d\'autre a peut-être accès à votre compte.'],
            'cta' => ['texte' => 'Changer mon mot de passe', 'url' => url('/mot-de-passe-oublie')],
        ];
    }

    /** Remise du matériel au demandeur : preuve de ce qui a été remis, quand, et de la date de retour. */
    public static function remiseEnregistree(Reservation $r): array
    {
        $e = $r->equipement;

        return [
            'objet' => "Remise enregistrée : {$e->nom} (".self::ref($r).')',
            'preheader' => 'À rapporter au plus tard le '.self::date($r->date_fin).'.',
            'etiquette' => 'Remise du matériel',
            'titre' => 'Le matériel vous a été remis',
            'badge' => ['texte' => 'Matériel remis', 'ton' => 'blue'],
            'intro' => ['Le gestionnaire a enregistré la remise de « '.$e->nom.' » ×'.$r->quantite.' à votre nom. Vous en êtes responsable jusqu\'à son retour.'],
            'alerte' => ['ton' => 'amber', 'titre' => 'À rapporter avant le '.self::date($r->date_fin),
                'texte' => 'Chaque jour de retard est facturé '.Amende::format(Amende::parJourRetard()).' ; un matériel endommagé entraîne une amende de '.Amende::format(Amende::dommage()).'.'],
            'sections' => [['titre' => 'Votre réservation', 'lignes' => array_merge(self::lignes($r, false), [['Remis le', self::dateMaj($r->remis_at ?? now())]])]],
            'cta' => ['texte' => 'Voir mes réservations', 'url' => url('/mes-reservations')],
        ];
    }

    /** Double authentification : code à usage unique envoyé après le mot de passe de l'administrateur. */
    public static function codeConnexion(User $u, string $code, int $minutes, string $appareil, string $ip): array
    {
        return [
            'objet' => 'Votre code de connexion SupAccess : '.$code,
            'preheader' => 'Code valable '.$minutes.' minutes.',
            'etiquette' => 'Vérification en deux étapes',
            'titre' => 'Votre code : '.substr($code, 0, 3).' '.substr($code, 3),
            'intro' => ['Bonjour '.self::prenom($u).', voici le code à saisir pour terminer votre connexion à l\'espace administration. Il est valable '.$minutes.' minutes et ne sert qu\'une fois.'],
            'sections' => [['titre' => 'Cette tentative de connexion', 'lignes' => [['Date', self::dateMaj(now())], ['Appareil', $appareil], ['Adresse IP', $ip]]]],
            'alerte' => ['ton' => 'red', 'titre' => 'Ce n\'est pas vous ?', 'texte' => 'Ne communiquez ce code à personne. Si vous n\'avez pas essayé de vous connecter, changez votre mot de passe sans attendre.'],
            'note' => 'Aucun membre de SupAccess ne vous demandera jamais ce code.',
        ];
    }

    /* ------------------------------------------------------------------ Comptes et accès */

    private static function profil(?string $role): string
    {
        return match ($role) {
            User::ADMIN => 'Administrateur',
            User::GESTIONNAIRE => 'Gestionnaire',
            default => 'Demandeur',
        };
    }

    /** Un administrateur désactive le compte : la personne en est prévenue par mail. */
    public static function compteDesactiveAdmin(User $u, User $admin): array
    {
        return [
            'objet' => 'Votre compte SupAccess a été désactivé',
            'preheader' => "L'administration a désactivé votre compte.",
            'etiquette' => 'Compte désactivé',
            'titre' => 'Votre compte a été désactivé',
            'badge' => ['texte' => 'Compte désactivé', 'ton' => 'red'],
            'intro' => ['Bonjour '.self::prenom($u).', l\'administration de SupAccess ('.$admin->name.') a désactivé votre compte le '.self::date(now()).'.'],
            'alerte' => [
                'ton' => 'red',
                'titre' => 'Ce que cela change',
                'texte' => 'Vous ne pouvez plus vous connecter à SupAccess ni déposer de demande de réservation tant que votre compte n\'est pas réactivé.',
            ],
            'sections' => [
                ['titre' => 'Votre compte', 'lignes' => [
                    ['Nom', $u->name], ['Adresse e-mail', $u->email], ['Profil', self::profil($u->role)], ['Désactivé le', self::dateMaj(now())],
                ]],
                ['titre' => 'Que faire ?', 'type' => 'puces', 'puces' => [
                    'Si du matériel est encore en votre possession, rapportez-le au gestionnaire.',
                    'Pour comprendre cette décision ou demander la réactivation de votre compte, contactez la direction de SUPDECO Dakar.',
                ]],
            ],
            'note' => 'Si vous pensez qu\'il s\'agit d\'une erreur, contactez la direction.',
        ];
    }

    public static function compteReactive(User $u, User $admin): array
    {
        return [
            'objet' => 'Votre compte SupAccess est de nouveau actif',
            'preheader' => 'Vous pouvez vous reconnecter.',
            'etiquette' => 'Compte réactivé',
            'titre' => 'Votre compte est de nouveau actif',
            'badge' => ['texte' => 'Compte actif', 'ton' => 'green'],
            'intro' => ['L\'administration ('.$admin->name.') a réactivé votre compte SupAccess. Vous pouvez de nouveau vous connecter.'],
            'cta' => ['texte' => 'Me connecter', 'url' => url(User::urlConnexion($u->role))],
        ];
    }

    /** L'administration a réinitialisé le mot de passe : soit par un lien (\$lien), soit par un mot de passe provisoire remis de vive voix. */
    public static function motDePasseReinitialiseParAdmin(User $u, User $admin, ?string $lien, int $minutes): array
    {
        $contenu = [
            'objet' => 'Votre mot de passe SupAccess a été réinitialisé',
            'preheader' => $lien ? 'Choisissez un nouveau mot de passe : ce lien expire dans '.$minutes.' minutes.' : 'Un mot de passe provisoire vous a été communiqué.',
            'etiquette' => 'Mot de passe',
            'titre' => 'Votre mot de passe a été réinitialisé',
            'badge' => ['texte' => 'Action de l\'administration', 'ton' => 'amber'],
            'alerte' => ['ton' => 'amber', 'titre' => 'Ce n\'était pas prévu ?', 'texte' => 'Si vous n\'avez rien demandé, signalez-le à l\'administration de SUPDECO.'],
        ];

        if ($lien) {
            $contenu['intro'] = [
                'Bonjour '.self::prenom($u).', l\'administration ('.$admin->name.') a réinitialisé votre mot de passe SupAccess. Vous avez été déconnecté de vos appareils.',
                'Choisissez un nouveau mot de passe avec le bouton ci-dessous (lien valable '.$minutes.' minutes, utilisable une seule fois).',
            ];
            $contenu['cta'] = ['texte' => 'Choisir mon mot de passe', 'url' => $lien];
        } else {
            $contenu['intro'] = [
                'Bonjour '.self::prenom($u).', l\'administration ('.$admin->name.') a défini un mot de passe provisoire pour votre compte SupAccess. Il vous a été communiqué directement ; pour votre sécurité, il ne figure pas dans ce message.',
                'Connectez-vous avec ce mot de passe, puis changez-le depuis votre profil.',
            ];
            $contenu['cta'] = ['texte' => 'Me connecter', 'url' => url(User::urlConnexion($u->role))];
        }

        return $contenu;
    }

    public static function motDePasseOublie(User $u, string $lien, int $minutes): array
    {
        return [
            'objet' => 'Réinitialisation de votre mot de passe SupAccess',
            'preheader' => 'Choisissez un nouveau mot de passe : ce lien expire dans '.$minutes.' minutes.',
            'etiquette' => 'Mot de passe oublié',
            'titre' => 'Réinitialisez votre mot de passe',
            'intro' => [
                'Bonjour '.self::prenom($u).', nous avons reçu une demande de réinitialisation du mot de passe de votre compte SupAccess.',
                'Ce lien est valable '.$minutes.' minutes et ne peut servir qu\'une seule fois.',
            ],
            'cta' => ['texte' => 'Choisir un nouveau mot de passe', 'url' => $lien],
            'note' => 'Si vous n\'êtes pas à l\'origine de cette demande, ignorez cet e-mail : votre mot de passe actuel reste inchangé.',
        ];
    }

    /* ------------------------------------------------------------------ Prolongations, liste d'attente, rappels */

    public static function prolongationDemandee(Prolongation $p): array
    {
        $r = $p->reservation;
        $e = $r->equipement;

        return [
            'objet' => "Demande de prolongation : {$e->nom} (".self::ref($r).')',
            'preheader' => "{$p->demandeur->name} demande à garder {$e->nom} plus longtemps.",
            'etiquette' => 'Prolongation demandée',
            'titre' => 'Une prolongation est à examiner',
            'badge' => ['texte' => 'En attente de décision', 'ton' => 'gold'],
            'intro' => ["{$p->demandeur->name} demande à prolonger sa réservation de « {$e->nom} » jusqu'au ".self::date($p->nouvelle_fin).'.'],
            'sections' => [['titre' => 'Détails', 'lignes' => [
                ['Référence', self::ref($r)], ['Équipement', $e->nom, $e->vignetteChemin()], ['Demandeur', $p->demandeur->name],
                ['Fin actuelle', self::dateMaj($r->date_fin)], ['Nouvelle fin demandée', self::dateMaj($p->nouvelle_fin)],
                ['Prolongation', self::duree($r->date_fin, $p->nouvelle_fin)], ['Motif', $p->motif ?: 'Non précisé'],
            ]]],
            'cta' => ['texte' => 'Examiner la demande', 'url' => url('/demandes?vue=prolongations')],
        ];
    }

    public static function prolongationAcceptee(Prolongation $p, ?User $g): array
    {
        $r = $p->reservation;
        $e = $r->equipement;

        return [
            'objet' => "Prolongation acceptée : {$e->nom}",
            'preheader' => "Vous pouvez garder {$e->nom} jusqu'au ".self::date($p->nouvelle_fin).'.',
            'etiquette' => 'Prolongation acceptée',
            'titre' => 'Votre prolongation est acceptée',
            'badge' => ['texte' => 'Acceptée', 'ton' => 'green'],
            'intro' => [($g ? $g->name : 'Le gestionnaire')." a accepté de prolonger votre réservation de « {$e->nom} »."],
            'alerte' => ['ton' => 'green', 'titre' => 'Nouvelle date de retour', 'texte' => 'Rapportez l\'équipement au plus tard le '.self::date($p->nouvelle_fin).'.'],
            'sections' => [['titre' => 'Votre réservation', 'lignes' => self::lignes($r, false)]],
            'cta' => ['texte' => 'Voir ma réservation', 'url' => url('/mes-reservations')],
        ];
    }

    public static function prolongationRefusee(Prolongation $p, ?User $g, string $raison): array
    {
        $r = $p->reservation;
        $e = $r->equipement;

        return [
            'objet' => "Prolongation refusée : {$e->nom}",
            'preheader' => 'Merci de rapporter l\'équipement à la date prévue.',
            'etiquette' => 'Prolongation refusée',
            'titre' => 'Votre prolongation n\'a pas été acceptée',
            'badge' => ['texte' => 'Refusée', 'ton' => 'red'],
            'intro' => [($g ? $g->name : 'Le gestionnaire')." n'a pas pu accepter la prolongation de votre réservation de « {$e->nom} »."],
            'alerte' => ['ton' => 'red', 'titre' => 'Motif', 'texte' => $raison],
            'sections' => [['titre' => 'Votre réservation', 'lignes' => self::lignes($r, false)]],
            'note' => 'La date de retour reste le '.self::date($r->date_fin).'.',
            'cta' => ['texte' => 'Voir ma réservation', 'url' => url('/mes-reservations')],
        ];
    }

    /** Liste d'attente : l'équipement demandé s'est libéré. */
    public static function disponibleAttente(Attente $a): array
    {
        $e = $a->equipement;
        $lien = url('/reservations/nouvelle?equipement='.$a->equipement_id
            .'&debut='.urlencode($a->date_debut->format('Y-m-d\TH:i')).'&fin='.urlencode($a->date_fin->format('Y-m-d\TH:i')).'&quantite='.$a->quantite);

        return [
            'objet' => "Bonne nouvelle : {$e->nom} est de nouveau disponible",
            'preheader' => 'Réservez vite : premier arrivé, premier servi.',
            'etiquette' => 'Disponible',
            'titre' => 'L\'équipement que vous attendiez est libre',
            'badge' => ['texte' => 'Disponible', 'ton' => 'green'],
            'intro' => ["« {$e->nom} » est de nouveau disponible sur la période pour laquelle vous aviez demandé à être prévenu."],
            'alerte' => ['ton' => 'amber', 'titre' => 'Premier arrivé, premier servi', 'texte' => 'Aucune réservation n\'a été faite à votre place : une autre personne peut le réserver avant vous.'],
            'sections' => [['titre' => 'Votre alerte', 'lignes' => [
                ['Équipement', $e->nom, $e->vignetteChemin()], ['Quantité', (string) $a->quantite],
                ['Début', self::dateMaj($a->date_debut)], ['Fin', self::dateMaj($a->date_fin)],
            ]]],
            'cta' => ['texte' => 'Réserver maintenant', 'url' => $lien],
        ];
    }

    /** Rappel automatique envoyé la veille de la date de retour. */
    public static function rappelEcheance(Reservation $r): array
    {
        $e = $r->equipement;

        return [
            'objet' => "Rappel : {$e->nom} est à rendre ".($r->date_fin->isToday() ? 'aujourd\'hui' : 'demain'),
            'preheader' => 'Date limite de retour : '.self::date($r->date_fin).'.',
            'etiquette' => 'Rappel de retour',
            'titre' => 'Pensez à rapporter le matériel',
            'badge' => ['texte' => 'À rendre bientôt', 'ton' => 'gold'],
            'intro' => ["Votre réservation de « {$e->nom} » ×{$r->quantite} se termine le ".self::date($r->date_fin).'. Merci de le rapporter au gestionnaire à temps.'],
            'alerte' => ['ton' => 'amber', 'titre' => 'Besoin de plus de temps ?', 'texte' => 'Vous pouvez demander une prolongation depuis « Mes réservations » avant la date de fin. Sans retour à temps, chaque jour de retard est facturé '.Amende::format(Amende::parJourRetard()).'.'],
            'sections' => [['titre' => 'Votre réservation', 'lignes' => self::lignes($r, false)]],
            'cta' => ['texte' => 'Voir ma réservation', 'url' => url('/mes-reservations')],
        ];
    }

    /* ------------------------------------------------------------------ Message générique */

    /** Pour les notifications sans mise en page dédiée : même charte, texte du message. */
    public static function generique(string $message, string $type = 'info', ?string $lien = null): array
    {
        [$etiquette, $ton] = match ($type) {
            'success' => ['Bonne nouvelle', 'green'],
            'warning' => ['À noter', 'amber'],
            'danger' => ['Important', 'red'],
            default => ['Information', 'blue'],
        };

        return [
            'objet' => 'SupAccess : '.mb_strimwidth($message, 0, 80, '…'),
            'preheader' => mb_strimwidth($message, 0, 110, '…'),
            'etiquette' => $etiquette,
            'titre' => 'Nouvelle notification',
            'intro' => [],
            'alerte' => ['ton' => $ton, 'texte' => $message],
            'cta' => $lien ? ['texte' => 'Ouvrir SupAccess', 'url' => url($lien)] : null,
        ];
    }
}
