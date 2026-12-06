<?php

namespace Tests\Feature;

use App\Mail\SupAccessMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** L'administration peut réinitialiser le mot de passe d'un compte (lien par e-mail ou mot de passe provisoire). */
class ReinitialisationParAdminTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $email, array $plus = []): User
    {
        $u = new User(['name' => ucfirst($role), 'email' => $email, 'password' => Hash::make('ancien123'), 'role' => $role, 'actif' => true]);
        $u->forceFill($plus)->save();   // forceFill : colonnes hors $fillable (session_token, bloque_at…)

        return $u;
    }

    public function test_l_admin_envoie_un_lien_de_reinitialisation(): void
    {
        Mail::fake();
        $admin = $this->user(User::ADMIN, 'admin@test.sn');
        $etudiant = $this->user(User::DEMANDEUR, 'etudiant@test.sn', ['session_token' => 'ancien']);

        $this->actingAs($admin)->post("/admin/utilisateurs/{$etudiant->id}/mot-de-passe", ['mode' => 'lien'])->assertSessionHas('success');

        Mail::assertSent(SupAccessMail::class, fn (SupAccessMail $m) => $m->hasTo('etudiant@test.sn') && str_contains($m->contenu['cta']['url'], '/reinitialiser-mot-de-passe/'));
        $this->assertNotSame('ancien', $etudiant->fresh()->session_token);
        $this->assertTrue(Hash::check('ancien123', $etudiant->fresh()->password));   // le mot de passe n'est pas encore changé
        $this->assertDatabaseHas('journal_activite', ['action' => 'mdp_reinitialise_admin']);
    }

    public function test_l_admin_definit_un_mot_de_passe_provisoire_et_debloque_le_compte(): void
    {
        Mail::fake();
        $admin = $this->user(User::ADMIN, 'admin@test.sn');
        $etudiant = $this->user(User::DEMANDEUR, 'etudiant@test.sn', ['bloque_at' => now(), 'tentatives_echouees' => 5]);

        $this->actingAs($admin)->post("/admin/utilisateurs/{$etudiant->id}/mot-de-passe", ['mode' => 'provisoire', 'password' => 'Provisoire#7'])->assertSessionHas('success');

        $etudiant->refresh();
        $this->assertTrue(Hash::check('Provisoire#7', $etudiant->password));
        $this->assertNull($etudiant->bloque_at);
        // L'e-mail prévient la personne mais ne contient jamais le mot de passe.
        Mail::assertSent(SupAccessMail::class, fn (SupAccessMail $m) => $m->hasTo('etudiant@test.sn') && ! str_contains(json_encode($m->contenu), 'Provisoire#7'));
    }

    public function test_le_mot_de_passe_provisoire_est_obligatoire_et_assez_long(): void
    {
        $admin = $this->user(User::ADMIN, 'admin@test.sn');
        $etudiant = $this->user(User::DEMANDEUR, 'etudiant@test.sn');

        $this->actingAs($admin)->post("/admin/utilisateurs/{$etudiant->id}/mot-de-passe", ['mode' => 'provisoire'])->assertSessionHasErrors('password');
        $this->actingAs($admin)->post("/admin/utilisateurs/{$etudiant->id}/mot-de-passe", ['mode' => 'provisoire', 'password' => 'court'])->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('ancien123', $etudiant->fresh()->password));
    }

    public function test_seul_l_admin_peut_reinitialiser_un_mot_de_passe(): void
    {
        // Comme toute la zone admin : un autre rôle est renvoyé vers son tableau de bord (403 pour une requête JSON).
        $gestionnaire = $this->user(User::GESTIONNAIRE, 'gest@test.sn');
        $etudiant = $this->user(User::DEMANDEUR, 'etudiant@test.sn');

        $this->actingAs($gestionnaire)->post("/admin/utilisateurs/{$etudiant->id}/mot-de-passe", ['mode' => 'provisoire', 'password' => 'Provisoire#7'])->assertRedirect('/tableau-de-bord');
        $this->actingAs($etudiant)->post("/admin/utilisateurs/{$etudiant->id}/mot-de-passe", ['mode' => 'provisoire', 'password' => 'Provisoire#7'])->assertRedirect('/tableau-de-bord');
        $this->assertTrue(Hash::check('ancien123', $etudiant->fresh()->password));
    }

    public function test_un_admin_ne_touche_pas_au_mot_de_passe_d_un_autre_admin_qu_il_n_a_pas_cree(): void
    {
        $admin = $this->user(User::ADMIN, 'admin1@test.sn');
        $autre = $this->user(User::ADMIN, 'admin2@test.sn');
        $cree = $this->user(User::ADMIN, 'admin3@test.sn', ['created_by' => $admin->id]);

        $this->actingAs($admin)->post("/admin/utilisateurs/{$autre->id}/mot-de-passe", ['mode' => 'provisoire', 'password' => 'Provisoire#7'])->assertSessionHas('error');
        $this->assertTrue(Hash::check('ancien123', $autre->fresh()->password));

        $this->actingAs($admin)->post("/admin/utilisateurs/{$cree->id}/mot-de-passe", ['mode' => 'provisoire', 'password' => 'Provisoire#7'])->assertSessionHas('success');
        $this->assertTrue(Hash::check('Provisoire#7', $cree->fresh()->password));
    }

    public function test_l_admin_n_utilise_pas_cette_action_sur_son_propre_compte(): void
    {
        $admin = $this->user(User::ADMIN, 'admin@test.sn');

        $this->actingAs($admin)->post("/admin/utilisateurs/{$admin->id}/mot-de-passe", ['mode' => 'provisoire', 'password' => 'Provisoire#7'])->assertSessionHas('error');
        $this->assertTrue(Hash::check('ancien123', $admin->fresh()->password));
    }
}
