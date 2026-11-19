<?php

namespace App\Console\Commands;

use App\Mail\SupAccessMail;
use App\Models\Categorie;
use App\Models\Equipement;
use App\Models\Reservation;
use App\Models\User;
use App\Services\CourrielFactory as F;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;

class ApercuMails extends Command
{
    protected $signature = 'mails:apercu {--envoyer= : Adresse e-mail qui recevra un exemplaire de chaque mail (test Brevo)}';

    protected $description = 'Génère un aperçu HTML de tous les e-mails (storage/app/apercu-mails) et, au choix, les envoie à une adresse de test';

    public function handle(): int
    {
        $dossier = storage_path('app/apercu-mails');
        File::ensureDirectoryExists($dossier);
        $dest = $this->option('envoyer');
        $noms = [User::DEMANDEUR => 'Awa Diop', User::GESTIONNAIRE => 'Cheikh Fall', User::ADMIN => 'Direction SUPDECO'];
        $logos = 'file:///'.str_replace('\\', '/', public_path('brand'));

        foreach ($this->exemples() as [$role, $fichier, $contenu]) {
            $html = (new SupAccessMail($noms[$role], $role, $contenu))->render();
            File::put("{$dossier}/{$fichier}.html", str_replace(url('/brand'), $logos, $html));

            if ($dest) {
                $contenu['objet'] = '[TEST] '.$contenu['objet'];
                Mail::to($dest)->send(new SupAccessMail($noms[$role], $role, $contenu));
            }
            $this->line("  {$fichier}.html  ({$role})");
        }

        $this->info("Aperçus enregistrés dans {$dossier}");
        if ($dest) {
            $this->info("Un exemplaire de chaque mail a été envoyé à {$dest}.");
        }

        return self::SUCCESS;
    }

    /** Données fictives : rien n'est enregistré en base. */
    private function exemples(): array
    {
        $cat = new Categorie(['nom' => 'Audiovisuel']);
        $projo = (new Equipement())->forceFill(['nom' => 'Vidéoprojecteur Epson EB-X49', 'quantite_totale' => 3,
            'description' => 'Projecteur XGA 3600 lumens, câble HDMI et télécommande fournis.'])->setRelation('categorie', $cat);
        $micro = (new Equipement())->forceFill(['nom' => 'Micro-cravate Rode Wireless GO', 'quantite_totale' => 4,
            'description' => 'Micro sans fil compact, idéal pour les présentations et les tournages.'])->setRelation('categorie', $cat);

        $awa = (new User())->forceFill(['name' => 'Awa Diop', 'email' => 'awa.diop@supdeco.sn', 'service' => 'Licence 3 Génie Logiciel',
            'role' => User::DEMANDEUR, 'actif' => true, 'created_at' => now()]);
        $gest = (new User())->forceFill(['name' => 'Cheikh Fall', 'email' => 'gestionnaire@supdeco.sn', 'role' => User::GESTIONNAIRE, 'actif' => true]);

        $reservation = fn (int $id, Equipement $e, Carbon $debut, Carbon $fin, string $motif) => (new Reservation())->forceFill([
            'id' => $id, 'quantite' => 2, 'date_debut' => $debut, 'date_fin' => $fin, 'motif' => $motif, 'created_at' => now(),
        ])->setRelation('equipement', $e)->setRelation('demandeur', $awa)->setRelation('gestionnaire', $gest);

        $r = $reservation(12, $projo, now()->addDays(2)->setTime(8, 0), now()->addDays(4)->setTime(17, 30), 'Soutenance de projet de fin de module devant le jury, salle B204.');
        $retard = $reservation(9, $projo, now()->subDays(8)->setTime(8, 0), now()->subDays(4)->setTime(16, 0), 'Travaux pratiques de présentation.');

        $iaAlternative = ['type' => 'ALTERNATIVE', 'alternative_id' => 2,
            'contenu' => 'Stock insuffisant sur la période (1 disponible(s) pour 2 demandé(s)). Alternative libre dans la même catégorie : « Micro-cravate Rode Wireless GO » (4 disponible(s)).'];
        $iaAccepter = ['type' => 'ACCEPTER', 'alternative_id' => null,
            'contenu' => 'Équipement disponible sur toute la période, limite de réservations respectée, aucun retard enregistré pour ce demandeur.'];

        return [
            [User::DEMANDEUR, '01-bienvenue', F::bienvenue($awa, 2, 7)],
            [User::DEMANDEUR, '02-demande-enregistree', F::demandeEnregistree($r, 1, 2)],
            [User::GESTIONNAIRE, '03-nouvelle-demande-ia-alternative', F::nouvelleDemande($r, $iaAlternative, $micro->nom, 1, 3, ['total' => 5, 'rendues' => 3, 'retards' => 1])],
            [User::GESTIONNAIRE, '03-nouvelle-demande-ia-accepter', F::nouvelleDemande($r, $iaAccepter, null, 3, 3, ['total' => 0, 'rendues' => 0, 'retards' => 0])],
            [User::DEMANDEUR, '04-acceptee', F::acceptee($r, $gest)],
            [User::DEMANDEUR, '05-refusee', F::refusee($r, $gest, 'Le matériel est réservé pour la journée portes ouvertes de l\'école.')],
            [User::DEMANDEUR, '05-annulee-apres-acceptation', F::refusee($r, $gest, 'Matériel retiré du service pour maintenance.', true)],
            [User::DEMANDEUR, '06-alternative-proposee', F::alternative($r, $micro, $gest)],
            [User::DEMANDEUR, '07-panne-reservation-impactee', F::panneDemandeur($r)],
            [User::GESTIONNAIRE, '08-panne-gestionnaire', F::panneGestionnaire($projo, 1, 'Lampe grillée, image très sombre.', collect([$r, $retard]), 3)],
            [User::DEMANDEUR, '09-rappel-retour-materiel', F::rappelRetour($retard)],
            [User::DEMANDEUR, '10-relance-gestionnaire', F::relance($retard, $gest)],
            [User::DEMANDEUR, '11-compte-desactive-par-ia', F::compteDesactive($retard)],
            [User::ADMIN, '12-alerte-retard-admin', F::retardAdmin($retard, 2, true)],
            [User::GESTIONNAIRE, '13-notification-generique', F::generique('Awa Diop a annulé sa réservation de Vidéoprojecteur.', 'warning', '/demandes')],
        ];
    }
}
