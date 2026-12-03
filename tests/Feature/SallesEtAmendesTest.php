<?php

namespace Tests\Feature;

use App\Models\Categorie;
use App\Models\Equipement;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Une salle ne se réserve pas plus de 3 jours ; des amendes impayées bloquent toute nouvelle réservation. */
class SallesEtAmendesTest extends TestCase
{
    use RefreshDatabase;

    private ReservationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(ReservationService::class);
    }

    private function user(string $email = 'a@test.sn', string $role = 'demandeur'): User
    {
        return User::create(['name' => 'Test '.$email, 'email' => $email, 'password' => 'secret123', 'role' => $role, 'actif' => true]);
    }

    private function equipement(string $categorie, int $qte = 1): Equipement
    {
        return Equipement::create(['nom' => 'Matériel '.$categorie, 'quantite_totale' => $qte, 'categorie_id' => Categorie::create(['nom' => $categorie])->id]);
    }

    private function demande(User $u, Equipement $e, int $jours): Reservation
    {
        $debut = now()->addDay()->setTime(9, 0);

        return $this->service->creer($u, [
            'equipement_id' => $e->id, 'quantite' => 1, 'motif' => 'Test',
            'date_debut' => $debut->toDateTimeString(), 'date_fin' => $debut->copy()->addDays($jours)->toDateTimeString(),
        ]);
    }

    private function reservationRendueAvecAmende(User $u, Equipement $e, int $montant = 1500): Reservation
    {
        return Reservation::create([
            'equipement_id' => $e->id, 'user_id' => $u->id, 'quantite' => 1, 'motif' => 'x', 'statut' => Reservation::RENDUE,
            'date_debut' => now()->subDays(10), 'date_fin' => now()->subDays(7), 'rendu_at' => now()->subDays(4),
            'jours_retard' => 3, 'amende' => $montant,
        ]);
    }

    public function test_une_salle_peut_etre_reservee_3_jours(): void
    {
        $r = $this->demande($this->user(), $this->equipement('Salles'), 3);

        $this->assertSame(Reservation::EN_ATTENTE, $r->statut);
    }

    public function test_une_salle_ne_peut_pas_etre_reservee_plus_de_3_jours(): void
    {
        try {
            $this->demande($this->user(), $this->equipement('Salles'), 4);
            $this->fail('La réservation de 4 jours aurait dû être refusée.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('date_fin', $e->errors());
        }
    }

    public function test_la_limite_de_3_jours_ne_concerne_que_les_salles(): void
    {
        $r = $this->demande($this->user(), $this->equipement('Informatique'), 5);

        $this->assertSame(Reservation::EN_ATTENTE, $r->statut);
    }

    public function test_une_amende_impayee_bloque_la_reservation_meme_s_il_reste_une_reservation_active(): void
    {
        $u = $this->user();
        $e = $this->equipement('Informatique', 5);
        $this->reservationRendueAvecAmende($u, $e);
        // Limite par défaut : 2 réservations actives. Une seule est utilisée : il en reste une.
        Reservation::create(['equipement_id' => $e->id, 'user_id' => $u->id, 'quantite' => 1, 'motif' => 'x', 'statut' => Reservation::ACCEPTEE,
            'date_debut' => now()->addDays(10), 'date_fin' => now()->addDays(11)]);

        try {
            $this->demande($u, $e, 1);
            $this->fail('La réservation aurait dû être bloquée par l\'amende impayée.');
        } catch (ValidationException $ex) {
            $this->assertStringContainsString('impayée', $ex->errors()['equipement_id'][0]);
        }
    }

    public function test_apres_le_paiement_de_l_amende_le_demandeur_peut_reserver(): void
    {
        $u = $this->user();
        $g = $this->user('g@test.sn', 'gestionnaire');
        $e = $this->equipement('Informatique', 5);
        $r = $this->reservationRendueAvecAmende($u, $e);
        $this->assertSame(1500, $this->service->amendesImpayees($u->id));

        $this->service->marquerAmendePayee($g, $r->load('equipement', 'demandeur'));

        $this->assertSame(0, $this->service->amendesImpayees($u->id));
        $this->assertSame(Reservation::EN_ATTENTE, $this->demande($u, $e, 1)->statut);
    }

    public function test_une_amende_ne_peut_etre_marquee_payee_qu_une_fois(): void
    {
        $u = $this->user();
        $g = $this->user('g@test.sn', 'gestionnaire');
        $r = $this->reservationRendueAvecAmende($u, $this->equipement('Informatique'));
        $this->service->marquerAmendePayee($g, $r->load('equipement', 'demandeur'));

        $this->expectException(DomainException::class);
        $this->service->marquerAmendePayee($g, $r->fresh()->load('equipement', 'demandeur'));
    }
}
