<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Crée le premier administrateur en production, sans les comptes de démonstration du DatabaseSeeder.
 * Réglé par ADMIN_EMAIL, ADMIN_PASSWORD (et ADMIN_NAME). Sans effet si le compte existe déjà : peut rester activé.
 */
class AdminInitialSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('supaccess.admin_initial.email');
        $mdp = config('supaccess.admin_initial.password');

        if (! $email || ! $mdp) {
            $this->command?->warn('ADMIN_EMAIL et ADMIN_PASSWORD sont requis : aucun administrateur créé.');

            return;
        }

        if (User::where('email', $email)->exists()) {
            return;
        }

        User::create([
            'name' => config('supaccess.admin_initial.nom'),
            'email' => $email,
            'password' => Hash::make($mdp),
            'role' => User::ADMIN,
            'service' => 'Direction',
        ]);
    }
}
