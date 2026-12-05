<?php

namespace Tests\Feature;

use App\Mail\SupAccessMail;
use App\Models\Categorie;
use App\Models\Equipement;
use App\Models\Parametre;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Photo obligatoire, amendes, mail de retour, blocage après 5 échecs et session unique. */
class SecuriteEtAmendesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['supaccess.double_authentification_admin' => false]);   // la double authentification a ses propres tests
    }

    private function user(string $role, ?string $email = null): User
    {
        return User::create(['name' => 'Test '.$role, 'email' => $email ?? $role.'-'.uniqid().'@test.sn', 'password' => Hash::make('secret123'), 'role' => $role, 'actif' => true]);
    }

    /** Simule un autre appareil : session vide et garde d'authentification réinitialisé. */
    private function autreAppareil(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
    }

    private function echecs(string $url, string $email, int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            $this->post($url, ['email' => $email, 'password' => 'mauvais']);
        }
    }

    /* ------------------------------------------------------------ Photo obligatoire */

    public function test_l_admin_ne_peut_pas_creer_un_compte_sans_photo(): void
    {
        Storage::fake('public');
        $admin = $this->user(User::ADMIN);
        $base = ['name' => 'Nouveau Gestionnaire', 'email' => 'nouveau@test.sn', 'role' => User::GESTIONNAIRE, 'service' => 'Logistique', 'password' => 'motdepasse1'];

        $this->actingAs($admin)->post('/admin/utilisateurs', $base)->assertSessionHasErrors('photo');
        $this->assertDatabaseMissing('users', ['email' => 'nouveau@test.sn']);

        $this->actingAs($admin)->post('/admin/utilisateurs', $base + ['photo' => UploadedFile::fake()->image('p.jpg', 300, 300)])->assertSessionHas('success');
        $cree = User::where('email', 'nouveau@test.sn')->firstOrFail();
        $this->assertNotNull($cree->photo);
        $this->assertSame($admin->id, (int) $cree->created_by);
    }

    /* ------------------------------------------------------------ Amendes et mail de retour */

    public function test_les_regles_d_amende_sont_affichees_dans_le_formulaire_de_reservation(): void
    {
        $this->withoutVite()->actingAs($this->user(User::DEMANDEUR))->get('/reservations/nouvelle')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Reservations/Form')
                ->where('regles.amende_retard', 500)->where('regles.amende_dommage', 5000)->etc());
    }

    public function test_l_admin_regle_les_montants_d_amende(): void
    {
        $this->actingAs($this->user(User::ADMIN))->put('/admin/parametres', [
            'limite' => 2, 'duree_max' => 7, 'seuil_retards' => 3, 'fenetre_retards' => 90, 'amende_retard' => 750, 'amende_dommage' => 8000,
        ])->assertSessionHas('success');

        $this->assertSame('750', (string) Parametre::valeur(Parametre::AMENDE_RETARD_JOUR, 500));
        $this->assertSame('8000', (string) Parametre::valeur(Parametre::AMENDE_DOMMAGE, 5000));
    }

    public function test_un_retour_en_retard_et_abime_calcule_l_amende_et_previent_le_demandeur_par_mail(): void
    {
        Mail::fake();
        $demandeur = $this->user(User::DEMANDEUR, 'etudiant@test.sn');
        $e = Equipement::create(['nom' => 'Caméra', 'quantite_totale' => 2, 'categorie_id' => Categorie::create(['nom' => 'Audiovisuel'])->id]);
        $fin = now()->subDays(2)->subHours(12);   // 2,5 jours de retard : 3 jours commencés
        $r = Reservation::create(['equipement_id' => $e->id, 'user_id' => $demandeur->id, 'quantite' => 1, 'date_debut' => $fin->copy()->subDay(), 'date_fin' => $fin, 'motif' => 'Test', 'statut' => Reservation::TERMINEE]);

        $this->actingAs($this->user(User::GESTIONNAIRE))->post("/demandes/{$r->id}/rendu", ['etat' => 'ABIME', 'note' => 'Objectif rayé'])->assertSessionHas('success');

        $r->refresh();
        $this->assertSame(3, (int) $r->jours_retard);
        $this->assertSame(3 * 500 + 5000, (int) $r->amende);
        Mail::assertSent(SupAccessMail::class, fn ($m) => $m->hasTo('etudiant@test.sn') && str_starts_with($m->contenu['objet'], 'Retour enregistré'));
        Mail::sent(SupAccessMail::class)->each(fn ($m) => $this->assertStringContainsString('SupAccess', $m->render()));   // le gabarit s'affiche sans erreur
    }

    public function test_un_retour_a_temps_et_en_bon_etat_n_a_pas_d_amende(): void
    {
        Mail::fake();
        $demandeur = $this->user(User::DEMANDEUR, 'etudiant@test.sn');
        $e = Equipement::create(['nom' => 'Caméra', 'quantite_totale' => 1, 'categorie_id' => Categorie::create(['nom' => 'Audiovisuel'])->id]);
        $r = Reservation::create(['equipement_id' => $e->id, 'user_id' => $demandeur->id, 'quantite' => 1, 'date_debut' => now()->subDays(2), 'date_fin' => now()->subMinutes(30), 'motif' => 'Test', 'statut' => Reservation::TERMINEE]);

        $this->actingAs($this->user(User::GESTIONNAIRE))->post("/demandes/{$r->id}/rendu", ['etat' => 'BON'])->assertSessionHas('success');

        $this->assertSame(0, (int) $r->fresh()->amende);   // moins d'une heure de tolérance
        Mail::assertSent(SupAccessMail::class, fn ($m) => $m->hasTo('etudiant@test.sn'));
    }

    /* ------------------------------------------------------------ Blocage après 5 échecs */

    public function test_cinq_echecs_bloquent_le_compte_et_envoient_un_mail_de_reinitialisation(): void
    {
        Mail::fake();
        $demandeur = $this->user(User::DEMANDEUR, 'etudiant@test.sn');

        $this->echecs('/connexion', 'etudiant@test.sn', 4);
        $this->assertNull($demandeur->fresh()->bloque_at);   // 4 échecs : pas encore bloqué

        $this->post('/connexion', ['email' => 'etudiant@test.sn', 'password' => 'mauvais'])->assertSessionHasErrors('email');
        $this->assertNotNull($demandeur->fresh()->bloque_at);
        Mail::assertSent(SupAccessMail::class, fn ($m) => $m->hasTo('etudiant@test.sn') && $m->contenu['objet'] === 'Votre compte SupAccess est bloqué');

        // Même avec le bon mot de passe, le compte reste bloqué.
        $this->post('/connexion', ['email' => 'etudiant@test.sn', 'password' => 'secret123'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_la_reinitialisation_du_mot_de_passe_debloque_le_compte(): void
    {
        Mail::fake();
        $gestionnaire = $this->user(User::GESTIONNAIRE, 'gest@test.sn');
        $this->echecs(User::urlConnexion(User::GESTIONNAIRE), 'gest@test.sn', 5);
        $this->assertNotNull($gestionnaire->fresh()->bloque_at);

        $token = Password::broker()->createToken($gestionnaire);
        $this->post('/reinitialiser-mot-de-passe', ['token' => $token, 'email' => 'gest@test.sn', 'password' => 'nouveau-mdp-123', 'password_confirmation' => 'nouveau-mdp-123'])
            ->assertRedirect(User::urlConnexion(User::GESTIONNAIRE));

        $this->assertNull($gestionnaire->fresh()->bloque_at);
        $this->assertSame(0, (int) $gestionnaire->fresh()->tentatives_echouees);
        \Illuminate\Support\Facades\RateLimiter::clear('gest@test.sn|gestionnaire|127.0.0.1');
        $this->post(User::urlConnexion(User::GESTIONNAIRE), ['email' => 'gest@test.sn', 'password' => 'nouveau-mdp-123'])->assertRedirect('/tableau-de-bord');
    }

    public function test_un_admin_seul_n_est_pas_bloque_mais_l_est_des_qu_il_y_a_deux_admins(): void
    {
        Mail::fake();
        $premier = $this->user(User::ADMIN, 'admin1@test.sn');

        $this->echecs(User::urlConnexion(User::ADMIN), 'admin1@test.sn', 5);
        $this->assertNull($premier->fresh()->bloque_at);   // seul admin : jamais bloqué (sinon plus personne ne pourrait débloquer)

        \Illuminate\Support\Facades\RateLimiter::clear('admin1@test.sn|admin|127.0.0.1');
        $this->user(User::ADMIN, 'admin2@test.sn');   // un second admin existe : le blocage s'applique
        $this->echecs(User::urlConnexion(User::ADMIN), 'admin1@test.sn', 5);
        $this->assertNotNull($premier->fresh()->bloque_at);
    }

    public function test_l_admin_peut_debloquer_un_compte_manuellement(): void
    {
        Mail::fake();
        $demandeur = $this->user(User::DEMANDEUR, 'etudiant@test.sn');
        $this->echecs('/connexion', 'etudiant@test.sn', 5);
        $this->assertNotNull($demandeur->fresh()->bloque_at);

        $this->actingAs($this->user(User::ADMIN))->post("/admin/utilisateurs/{$demandeur->id}/debloquer")->assertSessionHas('success');
        $this->assertNull($demandeur->fresh()->bloque_at);
    }

    /* ------------------------------------------------------------ Session unique */

    public function test_une_nouvelle_connexion_ferme_la_precedente_et_previent_par_mail(): void
    {
        Mail::fake();
        $user = $this->user(User::DEMANDEUR, 'etudiant@test.sn');

        // Appareil 1
        $this->post('/connexion', ['email' => 'etudiant@test.sn', 'password' => 'secret123'])->assertRedirect('/tableau-de-bord');
        $jetonAppareil1 = session('session_unique');
        $this->assertNotNull($jetonAppareil1);
        Mail::assertNotSent(SupAccessMail::class, fn ($m) => $m->contenu['objet'] === 'Nouvelle connexion à votre compte SupAccess');

        // Appareil 2 : nouvelle session pour le même compte
        $this->autreAppareil();
        $this->post('/connexion', ['email' => 'etudiant@test.sn', 'password' => 'secret123'])->assertRedirect('/tableau-de-bord');
        Mail::assertSent(SupAccessMail::class, fn ($m) => $m->hasTo('etudiant@test.sn') && $m->contenu['objet'] === 'Nouvelle connexion à votre compte SupAccess');

        // L'appareil 1 perd sa connexion
        $this->autreAppareil();
        $this->withSession(['session_unique' => $jetonAppareil1])->actingAs($user->fresh())->get('/tableau-de-bord')->assertRedirect('/connexion');
        $this->assertGuest();
    }

    public function test_la_session_unique_s_applique_aux_trois_roles(): void
    {
        Mail::fake();
        foreach ([[User::DEMANDEUR, '/connexion'], [User::GESTIONNAIRE, User::urlConnexion(User::GESTIONNAIRE)], [User::ADMIN, User::urlConnexion(User::ADMIN)]] as [$role, $url]) {
            $user = $this->user($role, "{$role}@test.sn");
            $this->post($url, ['email' => $user->email, 'password' => 'secret123'])->assertRedirect('/tableau-de-bord');
            $ancien = session('session_unique');
            $this->autreAppareil();
            $this->post($url, ['email' => $user->email, 'password' => 'secret123'])->assertRedirect('/tableau-de-bord');
            $this->autreAppareil();

            $this->withSession(['session_unique' => $ancien])->actingAs($user->fresh())->get('/tableau-de-bord')->assertRedirect($url);
            $this->autreAppareil();
        }
    }

    public function test_une_session_normale_reste_ouverte(): void
    {
        $user = $this->user(User::DEMANDEUR, 'etudiant@test.sn');
        $this->post('/connexion', ['email' => 'etudiant@test.sn', 'password' => 'secret123']);

        $this->withoutVite()->get('/equipements')->assertOk();
        $this->assertAuthenticatedAs($user);
    }
}
