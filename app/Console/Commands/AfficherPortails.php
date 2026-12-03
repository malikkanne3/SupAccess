<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Portails;
use Illuminate\Console\Command;

/** Affiche les adresses de connexion secrètes (à ne communiquer qu'aux personnes concernées). */
class AfficherPortails extends Command
{
    protected $signature = 'portails:afficher';

    protected $description = 'Affiche les adresses de connexion secrètes du gestionnaire et de l\'administrateur';

    public function handle(): int
    {
        $base = rtrim((string) config('app.url'), '/');
        $this->table(['Rôle', 'Adresse de connexion'], [
            ['Demandeur (publique)', $base.Portails::url(User::DEMANDEUR)],
            ['Gestionnaire (secrète)', $base.Portails::url(User::GESTIONNAIRE)],
            ['Administrateur (secrète)', $base.Portails::url(User::ADMIN)],
        ]);
        $this->warn('Ne publiez jamais les adresses secrètes. Pour les changer, définissez PORTAIL_ADMIN et PORTAIL_GESTIONNAIRE dans le .env.');

        return self::SUCCESS;
    }
}
