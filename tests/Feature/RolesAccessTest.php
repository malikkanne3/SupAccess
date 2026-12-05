<?php

namespace Tests\Feature;

use App\Models\Categorie;
use App\Models\Equipement;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Séparation stricte des rôles, portails de connexion distincts et données visibles par chaque rôle. */
class RolesAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['supaccess.double_authentification_admin' => false]);   // la double authentification a ses propres tests
    }

    private const MDP = 'secret123';

    private function user(string $role, bool $actif = true, ?string $email = null): User
    {
        return User::create([
            'name' => 'Test '.$role,
            'email' => $email ?? $role.'@test.sn',
            'password' => Hash::make(self::MDP),
            'role' => $role,
            'actif' => $actif,
        ]);
    }

    private function equipement(int $qte = 1, string $nom = 'Vidéoprojecteur'): Equipement
    {
        return Equipement::create(['nom' => $nom, 'quantite_totale' => $qte, 'categorie_id' => Categorie::create(['nom' => 'Audiovisuel'])->id]);
    }

    private function reservation(User $u, Equipement $e, string $statut, int $jours = 2): Reservation
    {
        return Reservation::create([
            'equipement_id' => $e->id, 'user_id' => $u->id, 'quantite' => 1,
            'date_debut' => now()->addDays($jours)->setTime(9, 0), 'date_fin' => now()->addDays($jours)->setTime(17, 0),
            'motif' => 'Test', 'statut' => $statut,
        ]);
    }

    /* ------------------------------------------------------------ Accès par rôle */

    public function test_un_visiteur_est_renvoye_vers_le_portail_de_la_zone_demandee(): void
    {
        $this->get('/tableau-de-bord')->assertRedirect('/connexion');
        $this->get('/admin/utilisateurs')->assertRedirect('/connexion');       // jamais vers une adresse secrète
        $this->get('/demandes')->assertRedirect('/connexion');
    }

    public function test_le_demandeur_ne_peut_ni_gerer_ni_administrer(): void
    {
        $demandeur = $this->user(User::DEMANDEUR);

        foreach (['/admin/utilisateurs', '/admin/rapports', '/admin/parametres', '/demandes', '/pannes', '/categories', '/equipements/creer'] as $url) {
            $this->actingAs($demandeur)->get($url)->assertRedirect('/tableau-de-bord');
        }
    }

    public function test_le_gestionnaire_n_accede_pas_a_ladministration_ni_aux_reservations_du_demandeur(): void
    {
        $gestionnaire = $this->user(User::GESTIONNAIRE);

        foreach (['/admin/utilisateurs', '/admin/rapports', '/admin/parametres', '/mes-reservations', '/reservations/nouvelle'] as $url) {
            $this->actingAs($gestionnaire)->get($url)->assertRedirect('/tableau-de-bord');
        }
    }

    public function test_ladmin_est_separe_du_gestionnaire_et_du_demandeur(): void
    {
        $admin = $this->user(User::ADMIN);

        foreach (['/demandes', '/pannes', '/categories', '/equipements', '/calendrier', '/mes-reservations', '/reservations/nouvelle'] as $url) {
            $this->actingAs($admin)->get($url)->assertRedirect('/tableau-de-bord');
        }
    }

    public function test_linscription_cree_toujours_un_demandeur(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $this->post('/inscription', [
            'photo' => \Illuminate\Http\UploadedFile::fake()->image('moi.jpg', 200, 200),
            'name' => 'Nouvel Etudiant',
            'email' => 'nouveau@test.sn',
            'password' => 'motdepasse1',
            'password_confirmation' => 'motdepasse1',
            'role' => 'admin', // tentative d'élévation de privilège : doit être ignorée
        ])->assertRedirect('/tableau-de-bord');

        $this->assertSame(User::DEMANDEUR, User::where('email', 'nouveau@test.sn')->value('role'));
    }

    public function test_seul_ladmin_peut_changer_un_role(): void
    {
        $gestionnaire = $this->user(User::GESTIONNAIRE);
        $demandeur = $this->user(User::DEMANDEUR);

        $this->actingAs($gestionnaire)
            ->put("/admin/utilisateurs/{$demandeur->id}", ['role' => User::ADMIN, 'actif' => true])
            ->assertRedirect('/tableau-de-bord');

        $this->assertSame(User::DEMANDEUR, $demandeur->fresh()->role);
    }

    public function test_ladmin_ne_peut_pas_se_retirer_ses_propres_droits(): void
    {
        $admin = $this->user(User::ADMIN);

        $this->actingAs($admin)
            ->put("/admin/utilisateurs/{$admin->id}", ['role' => User::DEMANDEUR, 'actif' => true])
            ->assertSessionHas('error');

        $this->assertSame(User::ADMIN, $admin->fresh()->role);
    }

    public function test_un_role_inconnu_est_refuse(): void
    {
        $admin = $this->user(User::ADMIN);
        $demandeur = $this->user(User::DEMANDEUR);

        $this->actingAs($admin)
            ->put("/admin/utilisateurs/{$demandeur->id}", ['role' => 'superadmin', 'actif' => true])
            ->assertSessionHasErrors('role');
    }

    public function test_un_compte_desactive_est_deconnecte_immediatement(): void
    {
        $gestionnaire = $this->user(User::GESTIONNAIRE, actif: false);

        $this->actingAs($gestionnaire)->get('/tableau-de-bord')->assertRedirect(User::urlConnexion(User::GESTIONNAIRE));
        $this->assertGuest();
    }

    /* ------------------------------------------------------------ Portails de connexion */

    public function test_chaque_portail_affiche_sa_propre_page_de_connexion(): void
    {
        foreach ([['/connexion', 'demandeur'], [User::urlConnexion(User::GESTIONNAIRE), 'gestionnaire'], [User::urlConnexion(User::ADMIN), 'admin']] as [$url, $portail]) {
            $this->withoutVite()->get($url)->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('Auth/Login')->where('portail', $portail)->etc());
        }
    }

    public function test_chaque_portail_connecte_uniquement_son_role(): void
    {
        $demandeur = $this->user(User::DEMANDEUR);
        $gestionnaire = $this->user(User::GESTIONNAIRE);
        $admin = $this->user(User::ADMIN);

        // Le bon portail fonctionne.
        $this->post(User::urlConnexion(User::ADMIN), ['email' => $admin->email, 'password' => self::MDP])->assertRedirect('/tableau-de-bord');
        $this->assertAuthenticatedAs($admin);
        $this->post('/deconnexion');

        $this->post(User::urlConnexion(User::GESTIONNAIRE), ['email' => $gestionnaire->email, 'password' => self::MDP])->assertRedirect('/tableau-de-bord');
        $this->assertAuthenticatedAs($gestionnaire);
        $this->post('/deconnexion');

        $this->post('/connexion', ['email' => $demandeur->email, 'password' => self::MDP])->assertRedirect('/tableau-de-bord');
        $this->assertAuthenticatedAs($demandeur);
        $this->post('/deconnexion');
    }

    public function test_un_identifiant_ne_marche_pas_sur_le_portail_dun_autre_role(): void
    {
        $demandeur = $this->user(User::DEMANDEUR);
        $gestionnaire = $this->user(User::GESTIONNAIRE);
        $admin = $this->user(User::ADMIN);

        $this->post(User::urlConnexion(User::ADMIN), ['email' => $demandeur->email, 'password' => self::MDP])->assertSessionHasErrors('email');
        $this->post(User::urlConnexion(User::ADMIN), ['email' => $gestionnaire->email, 'password' => self::MDP])->assertSessionHasErrors('email');
        $this->post(User::urlConnexion(User::GESTIONNAIRE), ['email' => $admin->email, 'password' => self::MDP])->assertSessionHasErrors('email');
        $this->post('/connexion', ['email' => $admin->email, 'password' => self::MDP])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_trop_de_tentatives_bloquent_temporairement_la_connexion(): void
    {
        $admin = $this->user(User::ADMIN);

        for ($i = 0; $i < 5; $i++) {
            $this->post(User::urlConnexion(User::ADMIN), ['email' => $admin->email, 'password' => 'mauvais'])->assertSessionHasErrors('email');
        }

        // 6e essai, même avec le bon mot de passe : refusé le temps de la pause.
        $this->post(User::urlConnexion(User::ADMIN), ['email' => $admin->email, 'password' => self::MDP])->assertSessionHasErrors('email');
        $this->assertStringContainsString('Trop de tentatives', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_la_deconnexion_ramene_au_portail_du_role(): void
    {
        $this->actingAs($this->user(User::ADMIN))->post('/deconnexion')->assertRedirect(User::urlConnexion(User::ADMIN));
        $this->actingAs($this->user(User::GESTIONNAIRE))->post('/deconnexion')->assertRedirect(User::urlConnexion(User::GESTIONNAIRE));
        $this->actingAs($this->user(User::DEMANDEUR))->post('/deconnexion')->assertRedirect('/connexion');
    }

    public function test_les_adresses_du_personnel_sont_secretes_et_les_anciennes_n_existent_plus(): void
    {
        $this->get('/admin/connexion')->assertNotFound();
        $this->get('/gestionnaire/connexion')->assertNotFound();

        $admin = User::urlConnexion(User::ADMIN);
        $gestionnaire = User::urlConnexion(User::GESTIONNAIRE);
        $this->assertNotSame($admin, $gestionnaire);
        $this->assertMatchesRegularExpression('#^/portail/[A-Za-z0-9_-]{20,}$#', $admin);
        $this->assertStringNotContainsString('admin', strtolower($admin));
        $this->assertStringNotContainsString('gestionnaire', strtolower($gestionnaire));

        $this->withoutVite()->get($admin)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
    }

    public function test_le_segment_secret_peut_etre_choisi_dans_le_env(): void
    {
        config(['supaccess.portails.admin' => 'mon-lien-perso-0123456789']);

        $this->assertSame('/portail/mon-lien-perso-0123456789', User::urlConnexion(User::ADMIN));
        $this->assertSame('/connexion', User::urlConnexion(User::DEMANDEUR));
    }

    public function test_un_visiteur_n_est_jamais_renvoye_vers_une_adresse_secrete_sauf_avec_son_cookie_de_portail(): void
    {
        $this->get('/admin/utilisateurs')->assertRedirect('/connexion');

        $this->withCookie('portail', 'admin')->get('/admin/utilisateurs')->assertRedirect(User::urlConnexion(User::ADMIN));
        $this->withCookie('portail', 'valeur-inconnue')->get('/admin/utilisateurs')->assertRedirect('/connexion');
    }

    /* ------------------------------------------------------------ Ce que voit le demandeur */

    public function test_le_catalogue_du_demandeur_ne_contient_aucune_donnee_de_stock(): void
    {
        $this->equipement(3);

        $this->withoutVite()->actingAs($this->user(User::DEMANDEUR))->get('/equipements')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Equipements/Index')
                ->has('equipements', 1, fn (Assert $e) => $e->where('nom', 'Vidéoprojecteur')
                    ->missing('quantite_totale')->missing('quantite_disponible')->missing('quantite_en_panne')->missing('etat')->etc())
                ->etc());
    }

    public function test_le_gestionnaire_voit_les_stocks_et_les_etats(): void
    {
        $this->equipement(3);

        $this->withoutVite()->actingAs($this->user(User::GESTIONNAIRE))->get('/equipements')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Equipements/Index')
                ->has('equipements', 1, fn (Assert $e) => $e->where('quantite_totale', 3)->has('quantite_disponible')->has('etat')->etc())
                ->etc());
    }

    public function test_la_fiche_dun_equipement_masque_stock_et_historique_au_demandeur(): void
    {
        $e = $this->equipement(2);
        $this->reservation($this->user(User::DEMANDEUR, email: 'autre@test.sn'), $e, Reservation::ACCEPTEE);

        $this->withoutVite()->actingAs($this->user(User::DEMANDEUR))->get("/equipements/{$e->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Equipements/Show')
                ->has('equipement', fn (Assert $eq) => $eq->where('nom', 'Vidéoprojecteur')->missing('quantite_totale')->missing('etat')->etc())
                ->has('historique', 0)
                ->has('pannes', 0)
                ->etc());
    }

    public function test_la_verification_de_disponibilite_ne_donne_pas_de_chiffres_au_demandeur(): void
    {
        $e = $this->equipement(2);
        $debut = now()->addDays(3)->setTime(9, 0)->format('Y-m-d\TH:i');
        $fin = now()->addDays(3)->setTime(17, 0)->format('Y-m-d\TH:i');

        $demandeur = $this->user(User::DEMANDEUR);

        $this->actingAs($demandeur)
            ->getJson("/equipements/{$e->id}/disponibilite?debut={$debut}&fin={$fin}&quantite=1")
            ->assertOk()->assertJsonPath('possible', true)->assertJsonMissingPath('total')->assertJsonMissingPath('disponible')->assertJsonMissingPath('en_panne');

        $this->actingAs($demandeur)
            ->getJson("/equipements/{$e->id}/disponibilite?debut={$debut}&fin={$fin}&quantite=5")
            ->assertOk()->assertJsonPath('possible', false);
    }

    public function test_le_refus_dune_demande_ne_revele_ni_stock_ni_panne(): void
    {
        $e = $this->equipement(1);
        $debut = now()->addDays(3)->setTime(9, 0)->format('Y-m-d\TH:i');
        $fin = now()->addDays(3)->setTime(17, 0)->format('Y-m-d\TH:i');

        $reponse = $this->actingAs($this->user(User::DEMANDEUR))
            ->post('/reservations', ['equipement_id' => $e->id, 'quantite' => 5, 'date_debut' => $debut, 'date_fin' => $fin, 'motif' => 'Test']);

        $reponse->assertSessionHasErrors('quantite');
        $message = session('errors')->first('quantite');
        $this->assertStringNotContainsString('exemplaire', $message);
        $this->assertStringNotContainsString('panne', $message);
        $this->assertDoesNotMatchRegularExpression('/\d/', $message);
    }

    /* ------------------------------------------------------------ Calendriers */

    public function test_le_calendrier_du_demandeur_ne_montre_que_ses_reservations_acceptees_ou_refusees(): void
    {
        $e = $this->equipement(5);
        $moi = $this->user(User::DEMANDEUR);
        $autre = $this->user(User::DEMANDEUR, email: 'autre@test.sn');

        $acceptee = $this->reservation($moi, $e, Reservation::ACCEPTEE, 2);
        $refusee = $this->reservation($moi, $e, Reservation::REFUSEE, 3);
        $this->reservation($moi, $e, Reservation::EN_ATTENTE, 4);   // en attente : pas affichée
        $this->reservation($autre, $e, Reservation::ACCEPTEE, 2);   // celle d'un autre : jamais affichée

        $reponse = $this->actingAs($moi)
            ->getJson('/calendrier/evenements?start='.now()->subDay()->format('Y-m-d').'&end='.now()->addDays(10)->format('Y-m-d'))
            ->assertOk()->assertJsonCount(2)->assertJsonMissingPath('0.details.demandeur');

        $ids = collect($reponse->json())->pluck('id')->sort()->values()->all();
        $this->assertSame([$acceptee->id, $refusee->id], $ids);
    }

    public function test_le_gestionnaire_a_le_calendrier_global_complet_avec_les_details(): void
    {
        $e = $this->equipement(5);
        $a = $this->user(User::DEMANDEUR);
        $b = $this->user(User::DEMANDEUR, email: 'autre@test.sn');

        $this->reservation($a, $e, Reservation::ACCEPTEE, 2);
        $this->reservation($a, $e, Reservation::EN_ATTENTE, 3);
        $this->reservation($b, $e, Reservation::REFUSEE, 4);
        $this->reservation($b, $e, Reservation::ANNULEE, 5);

        $this->actingAs($this->user(User::GESTIONNAIRE))
            ->getJson('/calendrier/evenements?start='.now()->subDay()->format('Y-m-d').'&end='.now()->addDays(10)->format('Y-m-d'))
            ->assertOk()->assertJsonCount(4)
            ->assertJsonStructure(['*' => ['id', 'statut', 'details' => ['equipement', 'quantite', 'motif', 'demandeur' => ['nom', 'email', 'service']]]]);
    }

    public function test_la_page_calendrier_du_demandeur_ne_contient_aucune_capacite(): void
    {
        $this->equipement(5);

        $this->withoutVite()->actingAs($this->user(User::DEMANDEUR))->get('/calendrier')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Calendrier/Index')->where('global', false)->has('equipements', 0)->etc());
    }
}
