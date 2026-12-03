<?php

namespace Tests\Feature;

use App\Models\AbonnementPush;
use App\Models\Notification;
use App\Models\User;
use App\Services\Notifier;
use App\Services\PushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Notifications push : abonnement des appareils, sécurité des adresses, et aucun effet de bord quand le service est inactif. */
class NotificationsPushTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/abc123';

    private function user(string $email = 'a@test.sn'): User
    {
        return User::create(['name' => 'Test '.$email, 'email' => $email, 'password' => Hash::make('secret123'), 'role' => 'demandeur', 'actif' => true]);
    }

    private function abonnement(string $endpoint = self::ENDPOINT): array
    {
        return ['endpoint' => $endpoint, 'keys' => ['p256dh' => 'cle-p256dh', 'auth' => 'cle-auth']];
    }

    public function test_un_utilisateur_peut_activer_les_notifications_push(): void
    {
        $u = $this->user();

        $this->actingAs($u)->postJson('/push/abonner', $this->abonnement())->assertOk();

        $this->assertDatabaseHas('abonnements_push', ['user_id' => $u->id, 'endpoint_hash' => AbonnementPush::empreinte(self::ENDPOINT)]);
    }

    public function test_un_meme_appareil_n_est_enregistre_qu_une_fois(): void
    {
        $u = $this->user();

        $this->actingAs($u)->postJson('/push/abonner', $this->abonnement())->assertOk();
        $this->actingAs($u)->postJson('/push/abonner', $this->abonnement())->assertOk();

        $this->assertSame(1, AbonnementPush::count());
    }

    public function test_une_adresse_qui_n_est_pas_un_service_push_est_refusee(): void
    {
        $u = $this->user();

        $this->actingAs($u)->postJson('/push/abonner', $this->abonnement('https://intranet.local/hook'))->assertStatus(422);
        $this->actingAs($u)->postJson('/push/abonner', $this->abonnement('http://fcm.googleapis.com/fcm/send/abc'))->assertStatus(422);
        $this->actingAs($u)->postJson('/push/abonner', $this->abonnement('https://evilgoogleapis.com/x'))->assertStatus(422);

        $this->assertSame(0, AbonnementPush::count());
    }

    public function test_on_ne_peut_desabonner_que_ses_propres_appareils(): void
    {
        $a = $this->user('a@test.sn');
        $b = $this->user('b@test.sn');
        $this->actingAs($a)->postJson('/push/abonner', $this->abonnement())->assertOk();

        $this->actingAs($b)->postJson('/push/desabonner', ['endpoint' => self::ENDPOINT])->assertOk();
        $this->assertSame(1, AbonnementPush::count());

        $this->actingAs($a)->postJson('/push/desabonner', ['endpoint' => self::ENDPOINT])->assertOk();
        $this->assertSame(0, AbonnementPush::count());
    }

    public function test_les_visiteurs_non_connectes_ne_peuvent_pas_s_abonner(): void
    {
        $this->postJson('/push/abonner', $this->abonnement())->assertStatus(401);
    }

    public function test_la_cle_publique_est_fournie_quand_le_push_est_configure(): void
    {
        config(['supaccess.push.public' => 'CLE_PUBLIQUE_TEST', 'supaccess.push.private' => 'CLE_PRIVEE_TEST']);

        $reponse = $this->actingAs($this->user())->getJson('/push/cle');

        // « cle » vaut la clé publique si la bibliothèque minishlink/web-push est installée, sinon null (push inactif).
        $reponse->assertOk()->assertJson(['cle' => class_exists(\Minishlink\WebPush\WebPush::class) ? 'CLE_PUBLIQUE_TEST' : null]);
    }

    public function test_sans_cles_le_push_est_desactive(): void
    {
        config(['supaccess.push.public' => null, 'supaccess.push.private' => null]);

        $this->actingAs($this->user())->getJson('/push/cle')->assertOk()->assertJson(['cle' => null]);
        $this->assertFalse(PushService::actif());
    }

    public function test_une_notification_existante_fonctionne_sans_configuration_push(): void
    {
        Mail::fake();
        config(['supaccess.push.public' => null, 'supaccess.push.private' => null]);
        $u = $this->user();

        Notifier::envoyer($u, 'Votre demande a été acceptée.', 'success', '/mes-reservations', false);

        $this->assertSame(1, Notification::where('user_id', $u->id)->count());
    }

    public function test_le_test_de_notification_sans_appareil_n_envoie_rien(): void
    {
        $this->actingAs($this->user())->postJson('/push/test')->assertOk()->assertJson(['envoyes' => 0]);
    }
}
