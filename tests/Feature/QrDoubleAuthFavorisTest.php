<?php

namespace Tests\Feature;

use App\Mail\SupAccessMail;
use App\Models\Categorie;
use App\Models\Equipement;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** QR code des équipements (scan, remise, étiquettes), double authentification de l'admin, favoris du demandeur. */
class QrDoubleAuthFavorisTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, ?string $email = null): User
    {
        return User::create(['name' => 'Test '.$role, 'email' => $email ?? $role.'-'.uniqid().'@test.sn', 'password' => Hash::make('secret123'), 'role' => $role, 'actif' => true]);
    }

    private function equipement(string $nom = 'Vidéoprojecteur', int $qte = 2): Equipement
    {
        return Equipement::create(['nom' => $nom, 'quantite_totale' => $qte, 'categorie_id' => Categorie::firstOrCreate(['nom' => 'Audiovisuel'])->id]);
    }

    private function reservation(User $u, Equipement $e, string $statut, $debut, $fin): Reservation
    {
        return Reservation::create(['equipement_id' => $e->id, 'user_id' => $u->id, 'quantite' => 1, 'date_debut' => $debut, 'date_fin' => $fin, 'motif' => 'Test', 'statut' => $statut]);
    }

    /** Dernier code à 6 chiffres envoyé par e-mail. */
    private function dernierCode(): string
    {
        $objet = Mail::sent(SupAccessMail::class)->last()->contenu['objet'];
        preg_match('/(\d{6})$/', $objet, $m);

        return $m[1];
    }

    /* ------------------------------------------------------------ QR code et scan */

    public function test_chaque_equipement_recoit_un_code_unique_utilise_dans_son_qr(): void
    {
        $a = $this->equipement('Caméra');
        $b = $this->equipement('Micro');

        $this->assertMatchesRegularExpression('/^[A-Z2-9]{8}$/', $a->code);
        $this->assertNotSame($a->code, $b->code);
        $this->assertStringEndsWith('/scan/'.$a->code, $a->urlScan());
    }

    public function test_le_scan_depend_du_role(): void
    {
        $e = $this->equipement();

        $this->actingAs($this->user(User::DEMANDEUR))->get('/scan/'.$e->code)->assertRedirect('/equipements/'.$e->id);
        $this->actingAs($this->user(User::ADMIN))->get('/scan/'.$e->code)->assertRedirect('/tableau-de-bord');
        $this->actingAs($this->user(User::GESTIONNAIRE))->get('/scan/CODEINCONNU')->assertNotFound();

        $this->withoutVite()->actingAs($this->user(User::GESTIONNAIRE))->get('/scan/'.strtolower($e->code))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Equipements/Scan')->where('equipement.code', $e->code)->etc());
    }

    public function test_un_visiteur_qui_scanne_doit_d_abord_se_connecter(): void
    {
        $e = $this->equipement();

        $this->get('/scan/'.$e->code)->assertRedirect('/connexion');
    }

    public function test_la_page_de_scan_propose_la_remise_et_le_retour(): void
    {
        $e = $this->equipement();
        $demandeur = $this->user(User::DEMANDEUR);
        $this->reservation($demandeur, $e, Reservation::ACCEPTEE, now()->addHour(), now()->addDays(2));                 // remise possible
        $this->reservation($demandeur, $e, Reservation::TERMINEE, now()->subDays(3), now()->subDay());                   // retour à enregistrer
        $this->reservation($demandeur, $e, Reservation::ACCEPTEE, now()->addDays(10), now()->addDays(11));              // trop tôt

        $this->withoutVite()->actingAs($this->user(User::GESTIONNAIRE))->get('/scan/'.$e->code)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Equipements/Scan')
                ->has('reservations', 3)
                ->where('reservations.0.peut_retour', true)    // la plus ancienne : le matériel en retard
                ->where('reservations.1.peut_remise', true)
                ->where('reservations.2.peut_remise', false)
                ->etc());
    }

    public function test_la_remise_est_enregistree_et_le_demandeur_est_prevenu_par_mail(): void
    {
        Mail::fake();
        $e = $this->equipement();
        $demandeur = $this->user(User::DEMANDEUR, 'etudiant@test.sn');
        $r = $this->reservation($demandeur, $e, Reservation::ACCEPTEE, now()->addHour(), now()->addDays(2));
        $gestionnaire = $this->user(User::GESTIONNAIRE);

        $this->actingAs($gestionnaire)->post("/demandes/{$r->id}/remise")->assertSessionHas('success');

        $this->assertNotNull($r->fresh()->remis_at);
        $this->assertSame($gestionnaire->id, (int) $r->fresh()->remis_par);
        Mail::assertSent(SupAccessMail::class, fn ($m) => $m->hasTo('etudiant@test.sn') && str_starts_with($m->contenu['objet'], 'Remise enregistrée'));
        Mail::sent(SupAccessMail::class)->each(fn ($m) => $this->assertStringContainsString('SupAccess', $m->render()));

        $this->actingAs($gestionnaire)->post("/demandes/{$r->id}/remise")->assertSessionHas('error');   // pas deux fois
    }

    public function test_la_remise_est_refusee_trop_tot_et_reservee_aux_gestionnaires(): void
    {
        $e = $this->equipement();
        $demandeur = $this->user(User::DEMANDEUR);
        $tot = $this->reservation($demandeur, $e, Reservation::ACCEPTEE, now()->addDays(3), now()->addDays(4));

        $this->actingAs($this->user(User::GESTIONNAIRE))->post("/demandes/{$tot->id}/remise")->assertSessionHas('error');
        $this->assertNull($tot->fresh()->remis_at);

        $this->actingAs($demandeur)->post("/demandes/{$tot->id}/remise")->assertRedirect('/tableau-de-bord');
    }

    public function test_les_etiquettes_sont_reservees_au_gestionnaire_et_contiennent_l_adresse_de_scan(): void
    {
        $e = $this->equipement();

        $this->actingAs($this->user(User::DEMANDEUR))->get("/equipements/{$e->id}/etiquette")->assertRedirect('/tableau-de-bord');

        $this->withoutVite()->actingAs($this->user(User::GESTIONNAIRE))->get("/equipements/{$e->id}/etiquette")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Equipements/Etiquettes')->where('solo', true)->where('etiquettes.0.url', $e->urlScan())->etc());

        $this->withoutVite()->actingAs($this->user(User::GESTIONNAIRE))->get('/etiquettes')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Equipements/Etiquettes')->where('solo', false)->has('etiquettes', 1)->etc());
    }

    /* ------------------------------------------------------------ Double authentification de l'admin */

    public function test_la_connexion_admin_demande_un_code_envoye_par_mail(): void
    {
        Mail::fake();
        config(['supaccess.double_authentification_admin' => true]);
        $admin = $this->user(User::ADMIN, 'admin@test.sn');

        $this->post(User::urlConnexion(User::ADMIN), ['email' => 'admin@test.sn', 'password' => 'secret123'])->assertRedirect(User::urlConnexion(User::ADMIN).'/verification');
        $this->assertGuest();   // pas encore connecté : il manque le code
        Mail::assertSent(SupAccessMail::class, fn ($m) => $m->hasTo('admin@test.sn') && str_starts_with($m->contenu['objet'], 'Votre code de connexion'));

        $this->post(User::urlConnexion(User::ADMIN).'/verification', ['code' => $this->dernierCode()])->assertRedirect('/tableau-de-bord');
        $this->assertAuthenticatedAs($admin);
    }

    public function test_un_mauvais_mot_de_passe_n_envoie_aucun_code(): void
    {
        Mail::fake();
        config(['supaccess.double_authentification_admin' => true]);
        $this->user(User::ADMIN, 'admin@test.sn');

        $this->post(User::urlConnexion(User::ADMIN), ['email' => 'admin@test.sn', 'password' => 'mauvais'])->assertSessionHasErrors('email');
        Mail::assertNothingSent();
    }

    public function test_un_mauvais_code_est_refuse_et_cinq_essais_annulent_la_tentative(): void
    {
        Mail::fake();
        config(['supaccess.double_authentification_admin' => true]);
        $this->user(User::ADMIN, 'admin@test.sn');
        $this->post(User::urlConnexion(User::ADMIN), ['email' => 'admin@test.sn', 'password' => 'secret123']);
        $code = $this->dernierCode();
        $url = User::urlConnexion(User::ADMIN).'/verification';
        $faux = $code === '111111' ? '222222' : '111111';

        $this->post($url, ['code' => $faux])->assertSessionHasErrors('code');
        $this->assertGuest();
        for ($i = 0; $i < 4; $i++) {
            $this->post($url, ['code' => $faux]);
        }

        // Après 5 essais : même le bon code ne fonctionne plus, il faut recommencer la connexion.
        $this->post($url, ['code' => $code])->assertRedirect(User::urlConnexion(User::ADMIN));
        $this->assertGuest();
    }

    public function test_le_code_expire_au_bout_de_dix_minutes(): void
    {
        Mail::fake();
        config(['supaccess.double_authentification_admin' => true]);
        $this->user(User::ADMIN, 'admin@test.sn');
        $this->post(User::urlConnexion(User::ADMIN), ['email' => 'admin@test.sn', 'password' => 'secret123']);
        $code = $this->dernierCode();

        $this->travel(11)->minutes();

        $this->post(User::urlConnexion(User::ADMIN).'/verification', ['code' => $code])->assertRedirect(User::urlConnexion(User::ADMIN));
        $this->assertGuest();
    }

    public function test_renvoyer_le_code_exige_une_minute_d_attente(): void
    {
        Mail::fake();
        config(['supaccess.double_authentification_admin' => true]);
        $this->user(User::ADMIN, 'admin@test.sn');
        $this->post(User::urlConnexion(User::ADMIN), ['email' => 'admin@test.sn', 'password' => 'secret123']);
        $url = User::urlConnexion(User::ADMIN).'/verification/renvoyer';

        $this->post($url)->assertSessionHasErrors('code');
        $this->travel(61)->seconds();
        $this->post($url)->assertRedirect(User::urlConnexion(User::ADMIN).'/verification');
        Mail::assertSent(SupAccessMail::class, 2);
    }

    public function test_la_page_de_verification_sans_connexion_en_cours_renvoie_au_portail(): void
    {
        $this->get(User::urlConnexion(User::ADMIN).'/verification')->assertRedirect(User::urlConnexion(User::ADMIN));
    }

    public function test_le_gestionnaire_et_le_demandeur_n_ont_pas_de_double_authentification(): void
    {
        config(['supaccess.double_authentification_admin' => true]);
        $this->user(User::GESTIONNAIRE, 'gest@test.sn');

        $this->post(User::urlConnexion(User::GESTIONNAIRE), ['email' => 'gest@test.sn', 'password' => 'secret123'])->assertRedirect('/tableau-de-bord');
        $this->assertAuthenticated();
    }

    public function test_la_double_authentification_peut_etre_desactivee(): void
    {
        config(['supaccess.double_authentification_admin' => false]);
        $admin = $this->user(User::ADMIN, 'admin@test.sn');

        $this->post(User::urlConnexion(User::ADMIN), ['email' => 'admin@test.sn', 'password' => 'secret123'])->assertRedirect('/tableau-de-bord');
        $this->assertAuthenticatedAs($admin);
    }

    /* ------------------------------------------------------------ Favoris */

    public function test_le_demandeur_ajoute_puis_retire_un_favori(): void
    {
        $demandeur = $this->user(User::DEMANDEUR);
        $e = $this->equipement();

        $this->actingAs($demandeur)->post("/favoris/{$e->id}")->assertSessionHas('success');
        $this->assertTrue($demandeur->favoris()->where('equipements.id', $e->id)->exists());

        $this->actingAs($demandeur)->post("/favoris/{$e->id}")->assertSessionHas('success');
        $this->assertFalse($demandeur->favoris()->where('equipements.id', $e->id)->exists());
    }

    public function test_le_catalogue_indique_les_favoris_et_sait_les_filtrer(): void
    {
        $demandeur = $this->user(User::DEMANDEUR);
        $aime = $this->equipement('Caméra');
        $this->equipement('Micro');
        $demandeur->favoris()->attach($aime->id);

        $this->withoutVite()->actingAs($demandeur)->get('/equipements')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Equipements/Index')->has('equipements', 2)->where('equipements.0.favori', true)->where('equipements.1.favori', false)->etc());

        $this->withoutVite()->actingAs($demandeur)->get('/equipements?favoris=1')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Equipements/Index')->has('equipements', 1)->where('equipements.0.nom', 'Caméra')->etc());
    }

    public function test_les_favoris_sont_propres_a_chaque_demandeur_et_reserves_aux_demandeurs(): void
    {
        $e = $this->equipement();
        $a = $this->user(User::DEMANDEUR);
        $b = $this->user(User::DEMANDEUR);
        $a->favoris()->attach($e->id);

        $this->withoutVite()->actingAs($b)->get('/equipements?favoris=1')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('equipements', 0)->etc());

        $this->actingAs($this->user(User::GESTIONNAIRE))->post("/favoris/{$e->id}")->assertRedirect('/tableau-de-bord');
    }
}
