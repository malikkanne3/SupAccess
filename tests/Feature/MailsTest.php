<?php

namespace Tests\Feature;

use App\Mail\SupAccessMail;
use App\Models\Categorie;
use App\Models\Equipement;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Chaque événement du cahier des charges déclenche le bon e-mail, au bon destinataire, et le modèle s'affiche sans erreur. */
class MailsTest extends TestCase
{
    use RefreshDatabase;

    private ReservationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->service = app(ReservationService::class);
    }

    private function user(string $role, string $email): User
    {
        return User::create(['name' => 'Test '.$role, 'email' => $email, 'password' => 'secret123', 'role' => $role, 'actif' => true]);
    }

    private function equipement(int $qte = 3, string $nom = 'Vidéoprojecteur', ?Categorie $cat = null): Equipement
    {
        return Equipement::create(['nom' => $nom, 'quantite_totale' => $qte, 'categorie_id' => ($cat ?? Categorie::create(['nom' => 'Audiovisuel']))->id]);
    }

    private function demande(User $u, Equipement $e): Reservation
    {
        return $this->service->creer($u, [
            'equipement_id' => $e->id, 'quantite' => 1, 'motif' => 'TP',
            'date_debut' => now()->addDays(2)->setTime(9, 0)->toDateTimeString(),
            'date_fin' => now()->addDays(2)->setTime(17, 0)->toDateTimeString(),
        ]);
    }

    private function reservation(User $u, Equipement $e, string $statut, int $joursFin): Reservation
    {
        return Reservation::create([
            'equipement_id' => $e->id, 'user_id' => $u->id, 'quantite' => 1, 'motif' => 'Test', 'statut' => $statut,
            'date_debut' => now()->addDays($joursFin - 1)->setTime(9, 0), 'date_fin' => now()->addDays($joursFin)->setTime(9, 0),
        ]);
    }

    private function envoyes(string $email, string $debutObjet)
    {
        return Mail::sent(SupAccessMail::class, fn ($m) => $m->hasTo($email) && str_starts_with($m->contenu['objet'], $debutObjet));
    }

    /** Rend tous les mails envoyés : une erreur dans le modèle Blade ferait échouer le test. */
    private function rendreTout(): void
    {
        $mails = Mail::sent(SupAccessMail::class);
        $this->assertNotEmpty($mails);
        $mails->each(fn ($m) => $this->assertStringContainsString('SupAccess', $m->render()));
    }

    public function test_inscription_envoie_le_mail_de_bienvenue(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $this->post('/inscription', ['name' => 'Awa Diop', 'email' => 'awa@test.sn', 'service' => 'L3', 'password' => 'secret123', 'password_confirmation' => 'secret123', 'photo' => \Illuminate\Http\UploadedFile::fake()->image('moi.jpg', 200, 200)])
            ->assertRedirect('/tableau-de-bord');

        $this->assertCount(1, $this->envoyes('awa@test.sn', 'Bienvenue'));
        $this->rendreTout();
    }

    public function test_une_demande_previent_le_demandeur_et_le_gestionnaire_avec_la_recommandation_ia(): void
    {
        $d = $this->user('demandeur', 'd@test.sn');
        $this->user('gestionnaire', 'g@test.sn');

        $this->demande($d, $this->equipement());

        $this->assertCount(1, $this->envoyes('d@test.sn', 'Demande enregistrée'));
        $versGestionnaire = $this->envoyes('g@test.sn', 'Nouvelle demande');
        $this->assertCount(1, $versGestionnaire);
        $this->assertNotEmpty($versGestionnaire->first()->contenu['ia']['libelle']);
        $this->rendreTout();
    }

    public function test_acceptation_refus_et_alternative_prevenent_le_demandeur(): void
    {
        $d = $this->user('demandeur', 'd@test.sn');
        $g = $this->user('gestionnaire', 'g@test.sn');
        $e = $this->equipement(3, 'Vidéoprojecteur', $cat = Categorie::create(['nom' => 'Audiovisuel']));
        $autre = $this->equipement(3, 'Autre vidéoprojecteur', $cat);

        $this->service->accepter($g, $this->demande($d, $e)->fresh());
        $this->assertCount(1, $this->envoyes('d@test.sn', 'Réservation acceptée'));

        $d2 = $this->user('demandeur', 'd2@test.sn');
        $this->service->refuser($g, $this->demande($d2, $e)->fresh(), 'Indisponible');
        $this->assertCount(1, $this->envoyes('d2@test.sn', 'Demande refusée'));

        $d3 = $this->user('demandeur', 'd3@test.sn');
        $this->service->proposerAlternative($g, $this->demande($d3, $e)->fresh(), $autre->id);
        $this->assertCount(1, $this->envoyes('d3@test.sn', 'Une alternative'));
        $this->rendreTout();
    }

    public function test_panne_previent_le_demandeur_impacte_et_le_gestionnaire(): void
    {
        $d = $this->user('demandeur', 'd@test.sn');
        $g = $this->user('gestionnaire', 'g@test.sn');
        $e = $this->equipement(1);
        $this->reservation($d, $e, Reservation::ACCEPTEE, 3);

        $this->actingAs($g)->post("/equipements/{$e->id}/pannes", ['quantite' => 1, 'description' => 'Lampe grillée']);

        $this->assertCount(1, $this->envoyes('d@test.sn', 'Important : votre réservation'));
        $this->assertCount(1, $this->envoyes('g@test.sn', 'Panne sur'));
        $this->rendreTout();
    }

    public function test_fin_de_periode_et_relance_prevenent_le_demandeur(): void
    {
        $d = $this->user('demandeur', 'd@test.sn');
        $g = $this->user('gestionnaire', 'g@test.sn');
        $e = $this->equipement(2);

        $this->reservation($d, $e, Reservation::ACCEPTEE, -1);
        $this->service->cloturerExpirees();
        $this->assertCount(1, $this->envoyes('d@test.sn', 'Il est temps de rendre'));

        $terminee = $this->reservation($d, $e, Reservation::TERMINEE, -2);
        $this->service->relancer($terminee->load('equipement', 'demandeur'), $g);
        $this->assertCount(1, $this->envoyes('d@test.sn', 'Rappel'));
        $this->rendreTout();
    }

    public function test_apres_3_jours_de_retard_l_ia_desactive_le_compte_et_previent_tout_le_monde(): void
    {
        $d = $this->user('demandeur', 'd@test.sn');
        $this->user('gestionnaire', 'g@test.sn');
        $this->user('admin', 'a@test.sn');
        $e = $this->equipement(2);

        $this->reservation($d, $e, Reservation::TERMINEE, -2);   // 2 jours : le compte reste actif
        $this->service->cloturerExpirees();
        $this->assertTrue($d->fresh()->actif);

        $this->reservation($d, $e, Reservation::TERMINEE, -4);   // 4 jours : désactivation automatique
        $this->service->cloturerExpirees();
        $this->assertFalse($d->fresh()->actif);
        $this->assertCount(1, $this->envoyes('d@test.sn', 'Votre compte SupAccess a été désactivé'));
        $this->assertCount(1, $this->envoyes('a@test.sn', 'Alerte retard'));
        $this->assertDatabaseHas('notifications', ['user_id' => User::where('email', 'g@test.sn')->value('id'), 'type' => 'danger']);

        // Réactivé par l'admin : la même réservation ne le désactive pas une seconde fois.
        $d->fresh()->update(['actif' => true]);
        $this->service->cloturerExpirees();
        $this->assertTrue($d->fresh()->actif);
        $this->rendreTout();
    }

    public function test_l_admin_est_alerte_une_seule_fois_apres_3_jours_de_retard(): void
    {
        $d = $this->user('demandeur', 'd@test.sn');
        $this->user('admin', 'a@test.sn');
        $e = $this->equipement(2);

        $this->reservation($d, $e, Reservation::TERMINEE, -2);   // 2 jours : pas encore d'alerte
        $this->service->cloturerExpirees();
        $this->assertCount(0, $this->envoyes('a@test.sn', 'Alerte retard'));

        $this->reservation($d, $e, Reservation::TERMINEE, -4);   // 4 jours : alerte
        $this->service->cloturerExpirees();
        $this->service->cloturerExpirees();                       // pas de doublon
        $this->assertCount(1, $this->envoyes('a@test.sn', 'Alerte retard'));
        $this->rendreTout();
    }
}
