<?php

namespace Tests\Feature;

use App\Mail\SupAccessMail;
use App\Models\Attente;
use App\Models\Categorie;
use App\Models\Equipement;
use App\Models\JournalActivite;
use App\Models\Notification;
use App\Models\Panne;
use App\Models\Parametre;
use App\Models\Prolongation;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Suppression de comptes, prolongation, liste d'attente, blocage, retour avec état, rappels, mot de passe oublié, journal. */
class NouvellesFonctionsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, ?string $email = null, array $extra = []): User
    {
        return User::create(array_merge([
            'name' => 'Test '.$role,
            'email' => $email ?? $role.'-'.uniqid().'@test.sn',
            'password' => Hash::make('secret123'),
            'role' => $role,
            'actif' => true,
        ], $extra));
    }

    private function equipement(int $qte = 1): Equipement
    {
        return Equipement::create(['nom' => 'Vidéoprojecteur', 'quantite_totale' => $qte, 'categorie_id' => Categorie::create(['nom' => 'Audiovisuel '.uniqid()])->id]);
    }

    private function reservation(User $u, Equipement $e, string $statut, $debut, $fin, int $quantite = 1): Reservation
    {
        return Reservation::create([
            'equipement_id' => $e->id, 'user_id' => $u->id, 'quantite' => $quantite,
            'date_debut' => $debut, 'date_fin' => $fin, 'motif' => 'Test', 'statut' => $statut,
        ]);
    }

    /* ------------------------------------------------------------ Suppression de comptes */

    public function test_ladmin_supprime_un_demandeur_et_son_adresse_est_liberee(): void
    {
        $admin = $this->user(User::ADMIN);
        $demandeur = $this->user(User::DEMANDEUR, 'etudiant@test.sn');

        $this->actingAs($admin)->delete("/admin/utilisateurs/{$demandeur->id}")->assertSessionHas('success');

        $this->assertTrue(User::withTrashed()->find($demandeur->id)->trashed());
        $this->assertNull(User::where('email', 'etudiant@test.sn')->first());
        $this->assertNotSame('etudiant@test.sn', User::withTrashed()->find($demandeur->id)->email);
    }

    public function test_un_admin_ne_supprime_que_les_admins_quil_a_crees(): void
    {
        $admin = $this->user(User::ADMIN);
        $autreAdmin = $this->user(User::ADMIN);
        $adminCree = $this->user(User::ADMIN, null, ['created_by' => $admin->id]);
        $adminDunAutre = $this->user(User::ADMIN, null, ['created_by' => $autreAdmin->id]);

        $this->actingAs($admin)->delete("/admin/utilisateurs/{$adminDunAutre->id}")->assertSessionHas('error');
        $this->assertFalse(User::withTrashed()->find($adminDunAutre->id)->trashed());

        $this->actingAs($admin)->delete("/admin/utilisateurs/{$adminCree->id}")->assertSessionHas('success');
        $this->assertTrue(User::withTrashed()->find($adminCree->id)->trashed());
    }

    public function test_un_admin_ne_peut_pas_supprimer_son_propre_compte(): void
    {
        $admin = $this->user(User::ADMIN);

        $this->actingAs($admin)->delete("/admin/utilisateurs/{$admin->id}")->assertSessionHas('error');
        $this->assertFalse(User::withTrashed()->find($admin->id)->trashed());
    }

    public function test_seul_ladmin_peut_supprimer_un_compte(): void
    {
        $gestionnaire = $this->user(User::GESTIONNAIRE);
        $demandeur = $this->user(User::DEMANDEUR);

        $this->actingAs($gestionnaire)->delete("/admin/utilisateurs/{$demandeur->id}")->assertRedirect('/tableau-de-bord');
        $this->assertFalse(User::withTrashed()->find($demandeur->id)->trashed());
    }

    public function test_un_compte_avec_du_materiel_non_rendu_ne_peut_pas_etre_supprime(): void
    {
        $demandeur = $this->user(User::DEMANDEUR);
        $this->reservation($demandeur, $this->equipement(), Reservation::TERMINEE, now()->subDays(3), now()->subDay());

        $this->actingAs($this->user(User::ADMIN))->delete("/admin/utilisateurs/{$demandeur->id}")->assertSessionHas('error');
        $this->assertFalse(User::withTrashed()->find($demandeur->id)->trashed());
    }

    public function test_la_desactivation_dun_compte_previent_la_personne_par_mail(): void
    {
        Mail::fake();
        $admin = $this->user(User::ADMIN);
        $demandeur = $this->user(User::DEMANDEUR, 'etudiant@test.sn');

        $this->actingAs($admin)->put("/admin/utilisateurs/{$demandeur->id}", ['role' => User::DEMANDEUR, 'actif' => false])->assertSessionHas('success');

        $this->assertFalse((bool) $demandeur->fresh()->actif);
        Mail::assertSent(SupAccessMail::class, fn ($m) => $m->hasTo('etudiant@test.sn'));
    }

    /* ------------------------------------------------------------ Prolongation */

    public function test_prolongation_demandee_puis_acceptee(): void
    {
        $demandeur = $this->user(User::DEMANDEUR);
        $e = $this->equipement(1);
        $r = $this->reservation($demandeur, $e, Reservation::ACCEPTEE, now()->addDay()->setTime(9, 0), now()->addDay()->setTime(17, 0));
        $nouvelleFin = now()->addDays(2)->setTime(17, 0);

        $this->actingAs($demandeur)->post("/reservations/{$r->id}/prolongation", ['nouvelle_fin' => $nouvelleFin->format('Y-m-d\TH:i'), 'motif' => 'Projet'])->assertSessionHas('success');
        $prolongation = Prolongation::first();
        $this->assertSame(Prolongation::EN_ATTENTE, $prolongation->statut);

        $this->actingAs($this->user(User::GESTIONNAIRE))->post("/prolongations/{$prolongation->id}/accepter")->assertSessionHas('success');

        $this->assertSame(Prolongation::ACCEPTEE, $prolongation->fresh()->statut);
        $this->assertSame($nouvelleFin->format('Y-m-d H:i'), $r->fresh()->date_fin->format('Y-m-d H:i'));
    }

    public function test_prolongation_refusee_laisse_la_reservation_inchangee(): void
    {
        $demandeur = $this->user(User::DEMANDEUR);
        $r = $this->reservation($demandeur, $this->equipement(1), Reservation::ACCEPTEE, now()->addDay()->setTime(9, 0), now()->addDay()->setTime(17, 0));
        $finInitiale = $r->date_fin->format('Y-m-d H:i');

        $this->actingAs($demandeur)->post("/reservations/{$r->id}/prolongation", ['nouvelle_fin' => now()->addDays(2)->format('Y-m-d\TH:i')]);
        $prolongation = Prolongation::first();

        $this->actingAs($this->user(User::GESTIONNAIRE))->post("/prolongations/{$prolongation->id}/refuser", ['motif_refus' => 'Réservé par un autre'])->assertSessionHas('success');

        $this->assertSame(Prolongation::REFUSEE, $prolongation->fresh()->statut);
        $this->assertSame($finInitiale, $r->fresh()->date_fin->format('Y-m-d H:i'));
    }

    public function test_une_prolongation_est_impossible_si_lequipement_est_pris_apres(): void
    {
        $e = $this->equipement(1);
        $demandeur = $this->user(User::DEMANDEUR);
        $r = $this->reservation($demandeur, $e, Reservation::ACCEPTEE, now()->addDay()->setTime(9, 0), now()->addDay()->setTime(17, 0));
        $this->reservation($this->user(User::DEMANDEUR), $e, Reservation::ACCEPTEE, now()->addDay()->setTime(18, 0), now()->addDays(3)->setTime(18, 0));

        $this->actingAs($demandeur)->post("/reservations/{$r->id}/prolongation", ['nouvelle_fin' => now()->addDays(2)->format('Y-m-d\TH:i')])->assertSessionHasErrors('nouvelle_fin');
        $this->assertSame(0, Prolongation::count());
    }

    /* ------------------------------------------------------------ Blocage après retards */

    public function test_le_demandeur_est_bloque_apres_le_seuil_de_retards(): void
    {
        $admin = $this->user(User::ADMIN);
        Parametre::definir(Parametre::SEUIL_BLOCAGE_RETARDS, 2, $admin->id);
        Parametre::definir(Parametre::FENETRE_RETARDS_JOURS, 90, $admin->id);

        $demandeur = $this->user(User::DEMANDEUR);
        $e = $this->equipement(3);
        foreach ([10, 20] as $jours) {   // deux retours rendus plus de 24 h après la date de fin
            $fin = now()->subDays($jours);
            $r = $this->reservation($demandeur, $e, Reservation::RENDUE, $fin->copy()->subDay(), $fin);
            $r->update(['rendu_at' => $fin->copy()->addDays(3)]);
        }

        $this->actingAs($demandeur)->post('/reservations', [
            'equipement_id' => $e->id, 'quantite' => 1, 'motif' => 'Test',
            'date_debut' => now()->addDays(3)->setTime(9, 0)->format('Y-m-d\TH:i'), 'date_fin' => now()->addDays(3)->setTime(17, 0)->format('Y-m-d\TH:i'),
        ])->assertSessionHasErrors('equipement_id');

        $this->assertSame(2, Reservation::where('user_id', $demandeur->id)->count());   // aucune nouvelle demande créée
    }

    /* ------------------------------------------------------------ Liste d'attente */

    public function test_la_liste_dattente_previent_quand_lequipement_se_libere(): void
    {
        Mail::fake();
        $e = $this->equipement(1);
        $debut = now()->addDays(2)->setTime(9, 0);
        $fin = now()->addDays(2)->setTime(17, 0);
        $proprietaire = $this->user(User::DEMANDEUR);
        $r = $this->reservation($proprietaire, $e, Reservation::ACCEPTEE, $debut, $fin);
        $attendeur = $this->user(User::DEMANDEUR);

        $this->actingAs($attendeur)->post('/liste-attente', [
            'equipement_id' => $e->id, 'quantite' => 1, 'date_debut' => $debut->format('Y-m-d\TH:i'), 'date_fin' => $fin->format('Y-m-d\TH:i'),
        ])->assertSessionHas('success');
        $this->assertSame(1, Attente::count());
        $this->assertNull(Attente::first()->notifie_at);

        // Le premier demandeur annule : l'équipement se libère, la personne en attente est prévenue.
        $this->actingAs($proprietaire)->post("/reservations/{$r->id}/annuler");

        $this->assertNotNull(Attente::first()->notifie_at);
        $this->assertSame(1, Notification::where('user_id', $attendeur->id)->where('message', 'like', '%de nouveau disponible%')->count());
    }

    public function test_pas_dalerte_si_lequipement_est_deja_disponible(): void
    {
        $e = $this->equipement(2);

        $this->actingAs($this->user(User::DEMANDEUR))->post('/liste-attente', [
            'equipement_id' => $e->id, 'quantite' => 1,
            'date_debut' => now()->addDays(2)->setTime(9, 0)->format('Y-m-d\TH:i'), 'date_fin' => now()->addDays(2)->setTime(17, 0)->format('Y-m-d\TH:i'),
        ])->assertSessionHas('error');
        $this->assertSame(0, Attente::count());
    }

    /* ------------------------------------------------------------ Retour avec état */

    public function test_un_retour_en_panne_cree_automatiquement_une_panne(): void
    {
        $e = $this->equipement(2);
        $demandeur = $this->user(User::DEMANDEUR);
        $r = $this->reservation($demandeur, $e, Reservation::TERMINEE, now()->subDays(2), now()->subDay());

        $this->actingAs($this->user(User::GESTIONNAIRE))->post("/demandes/{$r->id}/rendu", ['etat' => 'EN_PANNE', 'note' => 'Ne s\'allume plus'])->assertSessionHas('success');

        $r->refresh();
        $this->assertSame(Reservation::RENDUE, $r->statut);
        $this->assertSame('EN_PANNE', $r->etat_retour);
        $this->assertSame(1, Panne::where('equipement_id', $e->id)->count());
        $this->assertSame(1, $e->fresh()->quantiteEnPanne());
    }

    public function test_un_retour_abime_exige_une_description_et_ne_cree_pas_de_panne(): void
    {
        $e = $this->equipement(1);
        $r = $this->reservation($this->user(User::DEMANDEUR), $e, Reservation::TERMINEE, now()->subDays(2), now()->subDay());
        $gestionnaire = $this->user(User::GESTIONNAIRE);

        $this->actingAs($gestionnaire)->post("/demandes/{$r->id}/rendu", ['etat' => 'ABIME'])->assertSessionHasErrors('note');
        $this->assertSame(Reservation::TERMINEE, $r->fresh()->statut);

        $this->actingAs($gestionnaire)->post("/demandes/{$r->id}/rendu", ['etat' => 'ABIME', 'note' => 'Écran rayé'])->assertSessionHas('success');
        $this->assertSame('ABIME', $r->fresh()->etat_retour);
        $this->assertSame(0, Panne::count());
    }

    /* ------------------------------------------------------------ Rappel avant l'échéance */

    public function test_le_rappel_part_une_seule_fois_la_veille_du_retour(): void
    {
        Mail::fake();
        $demandeur = $this->user(User::DEMANDEUR);
        $r = $this->reservation($demandeur, $this->equipement(1), Reservation::ACCEPTEE, now()->subDays(2), now()->addHours(10));

        $this->artisan('reservations:rappeler')->assertSuccessful();
        $this->assertNotNull($r->fresh()->rappel_veille_at);
        $this->assertSame(1, Notification::where('user_id', $demandeur->id)->count());

        $this->artisan('reservations:rappeler')->assertSuccessful();
        $this->assertSame(1, Notification::where('user_id', $demandeur->id)->count());   // pas de doublon
    }

    public function test_pas_de_rappel_pour_un_emprunt_de_moins_de_24_heures(): void
    {
        $demandeur = $this->user(User::DEMANDEUR);
        $r = $this->reservation($demandeur, $this->equipement(1), Reservation::ACCEPTEE, now()->subHours(2), now()->addHours(3));

        $this->artisan('reservations:rappeler')->assertSuccessful();
        $this->assertNull($r->fresh()->rappel_veille_at);
    }

    /* ------------------------------------------------------------ Mot de passe oublié */

    public function test_le_lien_de_reinitialisation_est_envoye_et_permet_de_changer_le_mot_de_passe(): void
    {
        Mail::fake();
        $user = $this->user(User::GESTIONNAIRE, 'gest@test.sn');

        $this->post('/mot-de-passe-oublie', ['email' => 'gest@test.sn'])->assertRedirect('/mot-de-passe-oublie');
        Mail::assertSent(SupAccessMail::class, fn ($m) => $m->hasTo('gest@test.sn'));

        $token = Password::broker()->createToken($user);
        $this->post('/reinitialiser-mot-de-passe', ['token' => $token, 'email' => 'gest@test.sn', 'password' => 'nouveau-mdp-123', 'password_confirmation' => 'nouveau-mdp-123'])
            ->assertRedirect(User::urlConnexion(User::GESTIONNAIRE));

        $this->assertTrue(Hash::check('nouveau-mdp-123', $user->fresh()->password));
    }

    public function test_une_adresse_inconnue_recoit_la_meme_reponse_et_aucun_mail(): void
    {
        Mail::fake();

        $this->post('/mot-de-passe-oublie', ['email' => 'inconnu@test.sn'])->assertRedirect('/mot-de-passe-oublie');
        Mail::assertNothingSent();
    }

    public function test_un_jeton_invalide_est_refuse(): void
    {
        $this->user(User::DEMANDEUR, 'etu@test.sn');

        $this->post('/reinitialiser-mot-de-passe', ['token' => 'faux', 'email' => 'etu@test.sn', 'password' => 'nouveau-mdp-123', 'password_confirmation' => 'nouveau-mdp-123'])
            ->assertSessionHasErrors('email');
    }

    /* ------------------------------------------------------------ Journal d'activité */

    public function test_les_actions_sensibles_sont_inscrites_au_journal(): void
    {
        Mail::fake();
        $admin = $this->user(User::ADMIN);
        $demandeur = $this->user(User::DEMANDEUR);

        $this->actingAs($admin)->put("/admin/utilisateurs/{$demandeur->id}", ['role' => User::GESTIONNAIRE, 'actif' => true]);
        $this->actingAs($admin)->put("/admin/utilisateurs/{$demandeur->id}", ['role' => User::GESTIONNAIRE, 'actif' => false]);

        $this->assertTrue(JournalActivite::where('action', 'role_modifie')->where('user_id', $admin->id)->exists());
        $this->assertTrue(JournalActivite::where('action', 'compte_desactive')->exists());
    }

    public function test_le_journal_est_reserve_a_ladmin(): void
    {
        $this->actingAs($this->user(User::GESTIONNAIRE))->get('/admin/journal')->assertRedirect('/tableau-de-bord');

        $this->withoutVite()->actingAs($this->user(User::ADMIN))->get('/admin/journal')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Journal')->etc());
    }

    public function test_le_sondage_de_notifications_renvoie_les_compteurs(): void
    {
        $demandeur = $this->user(User::DEMANDEUR);
        Notification::create(['user_id' => $demandeur->id, 'type' => 'info', 'message' => 'Bonjour']);

        $this->actingAs($demandeur)->getJson('/notifications/live?apres=0')->assertOk()
            ->assertJsonStructure(['non_lues', 'en_attente', 'prolongations', 'dernier_id', 'nouvelles'])
            ->assertJsonPath('non_lues', 1)
            ->assertJsonCount(1, 'nouvelles');
    }
}
