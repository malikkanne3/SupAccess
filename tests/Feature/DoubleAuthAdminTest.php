<?php

namespace Tests\Feature;

use App\Mail\SupAccessMail;
use App\Models\User;
use App\Services\Portails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Administrateur : e-mail + mot de passe, puis un code à 6 chiffres reçu par e-mail. Les autres rôles ne sont pas concernés. */
class DoubleAuthAdminTest extends TestCase
{
    use RefreshDatabase;

    private const MDP = 'secret123';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['supaccess.double_auth_admin' => true]);   // désactivée par défaut dans phpunit.xml : les autres tests se connectent en admin sans code
    }

    private function user(string $role): User
    {
        return User::create(['name' => 'Test '.$role, 'email' => $role.'@test.sn', 'password' => Hash::make(self::MDP), 'role' => $role, 'actif' => true]);
    }

    private function connexion(string $url, User $u, string $mdp = self::MDP)
    {
        return $this->post($url, ['email' => $u->email, 'password' => $mdp]);
    }

    /** Code contenu dans le dernier e-mail envoyé. */
    private function codeRecu(): string
    {
        $code = '';
        Mail::assertSent(SupAccessMail::class, function (SupAccessMail $m) use (&$code) {
            $code = $m->contenu['code'] ?? $code;

            return true;
        });

        return $code;
    }

    private function mauvaisCode(string $code): string
    {
        return $code === '000000' ? '111111' : '000000';
    }

    public function test_le_mot_de_passe_seul_ne_connecte_pas_l_admin(): void
    {
        $admin = $this->user(User::ADMIN);

        $this->connexion(Portails::url(User::ADMIN), $admin)->assertRedirect('/verification');

        $this->assertGuest();
        Mail::assertSent(SupAccessMail::class, fn (SupAccessMail $m) => $m->hasTo($admin->email) && preg_match('/^\d{6}$/', $m->contenu['code']) === 1);
    }

    public function test_le_bon_code_ouvre_le_tableau_de_bord_et_ne_sert_qu_une_fois(): void
    {
        $admin = $this->user(User::ADMIN);
        $this->connexion(Portails::url(User::ADMIN), $admin);

        $this->post('/verification', ['code' => $this->codeRecu()])->assertRedirect('/tableau-de-bord');

        $this->assertAuthenticatedAs($admin);
        $this->assertNull($admin->fresh()->code_2fa);
    }

    public function test_un_code_incorrect_est_refuse(): void
    {
        $this->connexion(Portails::url(User::ADMIN), $this->user(User::ADMIN));

        $this->post('/verification', ['code' => $this->mauvaisCode($this->codeRecu())])->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_apres_5_codes_incorrects_le_code_est_annule(): void
    {
        $this->connexion(Portails::url(User::ADMIN), $this->user(User::ADMIN));
        $code = $this->codeRecu();

        for ($i = 0; $i < 5; $i++) {
            $reponse = $this->post('/verification', ['code' => $this->mauvaisCode($code)]);
        }
        $reponse->assertRedirect(Portails::url(User::ADMIN));

        $this->post('/verification', ['code' => $code])->assertRedirect('/connexion');
        $this->assertGuest();
    }

    public function test_un_code_expire_est_refuse(): void
    {
        $admin = $this->user(User::ADMIN);
        $this->connexion(Portails::url(User::ADMIN), $admin);
        $code = $this->codeRecu();
        User::whereKey($admin->id)->update(['code_2fa_expire_at' => now()->subMinute()]);

        $this->post('/verification', ['code' => $code])->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_un_mauvais_mot_de_passe_n_envoie_aucun_code(): void
    {
        $this->connexion(Portails::url(User::ADMIN), $this->user(User::ADMIN), 'faux-mot-de-passe')->assertSessionHasErrors('email');

        Mail::assertNothingSent();
        $this->assertGuest();
    }

    public function test_le_code_peut_etre_renvoye_apres_un_delai(): void
    {
        $admin = $this->user(User::ADMIN);
        $this->connexion(Portails::url(User::ADMIN), $admin);

        $this->post('/verification/renvoyer')->assertSessionHasErrors('code');   // trop tôt

        User::whereKey($admin->id)->update(['code_2fa_envoye_at' => now()->subMinutes(2)]);
        $this->post('/verification/renvoyer')->assertRedirect('/verification');
        Mail::assertSent(SupAccessMail::class, 2);
    }

    public function test_la_page_du_code_sans_mot_de_passe_valide_renvoie_vers_la_connexion(): void
    {
        $this->get('/verification')->assertRedirect('/connexion');
        $this->post('/verification', ['code' => '123456'])->assertRedirect('/connexion');
    }

    public function test_demandeur_et_gestionnaire_se_connectent_sans_code(): void
    {
        $demandeur = $this->user(User::DEMANDEUR);
        $this->connexion('/connexion', $demandeur)->assertRedirect('/tableau-de-bord');
        $this->assertAuthenticatedAs($demandeur);
        $this->post('/deconnexion');

        $gestionnaire = $this->user(User::GESTIONNAIRE);
        $this->connexion(Portails::url(User::GESTIONNAIRE), $gestionnaire)->assertRedirect('/tableau-de-bord');
        $this->assertAuthenticatedAs($gestionnaire);
    }

    public function test_la_double_authentification_peut_etre_desactivee(): void
    {
        config(['supaccess.double_auth_admin' => false]);
        $admin = $this->user(User::ADMIN);

        $this->connexion(Portails::url(User::ADMIN), $admin)->assertRedirect('/tableau-de-bord');

        $this->assertAuthenticatedAs($admin);
    }
}
