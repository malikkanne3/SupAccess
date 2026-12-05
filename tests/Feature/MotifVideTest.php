<?php

namespace Tests\Feature;

use App\Models\Categorie;
use App\Models\Equipement;
use App\Models\Recommandation;
use App\Models\User;
use App\Services\RecommendationService;
use App\Services\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Un motif vide de sens (« rien ») fait recommander le refus au gestionnaire. */
class MotifVideTest extends TestCase
{
    use RefreshDatabase;

    private function demande(string $motif)
    {
        $u = User::create(['name' => 'Demandeur', 'email' => 'd@test.sn', 'password' => 'secret123', 'role' => 'demandeur', 'actif' => true]);
        $e = Equipement::create(['nom' => 'Projecteur', 'quantite_totale' => 5, 'categorie_id' => Categorie::create(['nom' => 'Informatique'])->id]);
        $debut = now()->addDay()->setTime(9, 0);

        return app(ReservationService::class)->creer($u, [
            'equipement_id' => $e->id, 'quantite' => 1, 'motif' => $motif,
            'date_debut' => $debut->toDateTimeString(), 'date_fin' => $debut->copy()->addDay()->toDateTimeString(),
        ]);
    }

    public function test_le_motif_rien_fait_recommander_le_refus(): void
    {
        $r = $this->demande('rien');

        $reco = Recommandation::where('reservation_id', $r->id)->firstOrFail();
        $this->assertSame('REFUSER', $reco->type);
        $this->assertStringContainsString('motif', $reco->contenu);
    }

    public function test_un_motif_serieux_n_est_pas_refuse_par_la_regle(): void
    {
        $r = $this->demande('Présentation du projet de fin d\'année');

        $this->assertSame('ACCEPTER', Recommandation::where('reservation_id', $r->id)->firstOrFail()->type);
    }

    public function test_variantes_de_motif_vide(): void
    {
        $ia = app(RecommendationService::class);

        foreach (['Rien', ' RIEN. ', 'aucun', 'N/A', 'xxxx', '...', 'Pas de motif', 'test'] as $motif) {
            $this->assertTrue($ia->motifVide($motif), "« {$motif} » devrait être jugé vide");
        }
        foreach (['Cours de réseaux', 'Rien à signaler sur le planning, besoin pour le TP', 'Soutenance'] as $motif) {
            $this->assertFalse($ia->motifVide($motif), "« {$motif} » ne devrait pas être jugé vide");
        }
    }
}
