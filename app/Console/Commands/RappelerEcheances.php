<?php

namespace App\Console\Commands;

use App\Services\ReservationService;
use Illuminate\Console\Command;

/** Rappel automatique la veille de la date de retour (notification + e-mail), une seule fois par réservation. */
class RappelerEcheances extends Command
{
    protected $signature = 'reservations:rappeler';

    protected $description = 'Envoie le rappel de retour aux demandeurs dont la réservation se termine dans les 24 prochaines heures';

    public function handle(ReservationService $service): int
    {
        $this->info($service->rappelerEcheances().' rappel(s) envoyé(s).');

        return self::SUCCESS;
    }
}
