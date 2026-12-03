<?php

namespace Tests\Feature;

use App\Models\Categorie;
use App\Models\Equipement;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Photo de profil : inscription, profil de chaque rôle, et visibilité pour le gestionnaire et l'administrateur. */
class PhotosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Mail::fake();
    }

    private function user(string $role, string $email): User
    {
        return User::create(['name' => 'Test '.$role, 'email' => $email, 'password' => 'secret123', 'role' => $role, 'actif' => true]);
    }

    private function inscription(array $extra = [])
    {
        return $this->post('/inscription', array_merge([
            'name' => 'Awa Diop', 'email' => 'awa@test.sn', 'service' => 'L3',
            'password' => 'secret123', 'password_confirmation' => 'secret123',
            'photo' => UploadedFile::fake()->image('moi.jpg', 300, 300),
        ], $extra));
    }

    public function test_l_inscription_enregistre_la_photo(): void
    {
        $this->inscription(['photo' => UploadedFile::fake()->image('moi.jpg', 300, 300)])->assertRedirect('/tableau-de-bord');

        $u = User::where('email', 'awa@test.sn')->firstOrFail();
        $this->assertNotNull($u->photo);
        Storage::disk('public')->assertExists($u->photo);
        $this->assertSame('/storage/'.$u->photo, $u->photo_url);
    }

    public function test_la_photo_est_obligatoire_a_l_inscription(): void
    {
        $this->post('/inscription', [
            'name' => 'Awa Diop', 'email' => 'awa@test.sn', 'service' => 'L3',
            'password' => 'secret123', 'password_confirmation' => 'secret123',
        ])->assertSessionHasErrors('photo');

        $this->assertDatabaseMissing('users', ['email' => 'awa@test.sn']);   // pas de compte, donc pas de connexion possible
    }

    public function test_l_inscription_refuse_un_fichier_qui_n_est_pas_une_image(): void
    {
        $this->inscription(['photo' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf')])->assertSessionHasErrors('photo');
        $this->assertDatabaseMissing('users', ['email' => 'awa@test.sn']);
    }

    public function test_l_inscription_refuse_une_photo_trop_lourde(): void
    {
        $this->inscription(['photo' => UploadedFile::fake()->image('grosse.jpg')->size(4000)])->assertSessionHasErrors('photo');
    }

    public function test_chaque_role_peut_ajouter_remplacer_et_supprimer_sa_photo(): void
    {
        foreach ([User::DEMANDEUR, User::GESTIONNAIRE, User::ADMIN] as $role) {
            $u = $this->user($role, "{$role}@test.sn");

            $this->actingAs($u)->post('/profil/photo', ['photo' => UploadedFile::fake()->image('a.jpg', 200, 200)])->assertSessionHasNoErrors();
            $premiere = $u->fresh()->photo;
            $this->assertNotNull($premiere, $role);
            Storage::disk('public')->assertExists($premiere);

            $this->actingAs($u)->post('/profil/photo', ['photo' => UploadedFile::fake()->image('b.png', 200, 200)]);
            $seconde = $u->fresh()->photo;
            $this->assertNotSame($premiere, $seconde);
            Storage::disk('public')->assertMissing($premiere);   // l'ancienne photo est effacée
            Storage::disk('public')->assertExists($seconde);

            $this->actingAs($u)->delete('/profil/photo');
            $this->assertNull($u->fresh()->photo, $role);
            Storage::disk('public')->assertMissing($seconde);
        }
    }

    public function test_le_profil_et_la_barre_laterale_recoivent_l_url_de_la_photo(): void
    {
        $u = $this->user(User::GESTIONNAIRE, 'g@test.sn');
        $this->actingAs($u)->post('/profil/photo', ['photo' => UploadedFile::fake()->image('a.jpg', 200, 200)]);
        $url = $u->fresh()->photo_url;

        $this->withoutVite()->actingAs($u->fresh())->get('/profil')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Profil/Edit')
                ->where('profil.photo_url', $url)->where('auth.user.photo_url', $url)->has('stats.traitees')->etc());
    }

    public function test_l_admin_voit_les_photos_et_peut_filtrer_les_comptes_sans_photo(): void
    {
        $admin = $this->user(User::ADMIN, 'a@test.sn');
        $avec = $this->user(User::DEMANDEUR, 'avec@test.sn');
        $this->user(User::DEMANDEUR, 'sans@test.sn');
        $this->actingAs($avec)->post('/profil/photo', ['photo' => UploadedFile::fake()->image('a.jpg', 200, 200)]);

        $this->withoutVite()->actingAs($admin)->get('/admin/utilisateurs')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Utilisateurs')
                ->where('users.data', fn ($u) => collect($u)->firstWhere('email', 'avec@test.sn')['photo_url'] !== null
                    && collect($u)->firstWhere('email', 'sans@test.sn')['photo_url'] === null)
                ->where('resume.sans_photo', 2)->etc());   // « sans » et l'admin lui-même

        $this->withoutVite()->actingAs($admin)->get('/admin/utilisateurs?statut=sans_photo')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('users.data', fn ($u) => collect($u)->pluck('email')->doesntContain('avec@test.sn'))->etc());
    }

    public function test_le_gestionnaire_voit_la_photo_du_demandeur_dans_les_demandes(): void
    {
        $g = $this->user(User::GESTIONNAIRE, 'g@test.sn');
        $d = $this->user(User::DEMANDEUR, 'd@test.sn');
        $this->actingAs($d)->post('/profil/photo', ['photo' => UploadedFile::fake()->image('a.jpg', 200, 200)]);
        $e = Equipement::create(['nom' => 'Vidéoprojecteur', 'quantite_totale' => 2, 'categorie_id' => Categorie::create(['nom' => 'AV'])->id]);
        Reservation::create([
            'equipement_id' => $e->id, 'user_id' => $d->id, 'quantite' => 1, 'motif' => 'TP', 'statut' => Reservation::EN_ATTENTE,
            'date_debut' => now()->addDay()->setTime(9, 0), 'date_fin' => now()->addDay()->setTime(17, 0),
        ]);

        $this->withoutVite()->actingAs($g)->get('/demandes')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Reservations/Gestion')
                ->where('reservations.0.photo_url', $d->fresh()->photo_url)->etc());
    }

    public function test_le_demandeur_n_accede_pas_a_la_liste_des_utilisateurs(): void
    {
        $d = $this->user(User::DEMANDEUR, 'd@test.sn');
        $this->withoutVite()->actingAs($d)->get('/admin/utilisateurs')->assertRedirect();   // zone réservée à l'admin
    }
}
