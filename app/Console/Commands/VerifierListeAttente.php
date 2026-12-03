<?php

namespace App\Console\Commands;

use App\Services\ListeAttenteService;
use Illuminate\Console\Command;

/** Filet de sécurité : prévient les demandeurs de la liste d'attente dont l'équipement s'est libéré. */
class VerifierListeAttente extends Command
{
    protected $signature = 'attente:verifier';

    protected $description = "Vérifie la liste d'attente et envoie les alertes de disponibilité";

    public function handle(ListeAttenteService $service): int
    {
        $this->info($service->verifier().' alerte(s) envoyée(s).');

        return self::SUCCESS;
    }
}
