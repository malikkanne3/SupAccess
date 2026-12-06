<?php

namespace App\Services;

use App\Models\JournalActivite;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Journal d'activité : Journal::noter('action', 'phrase lisible', $objetConcerné).
 * Un échec d'écriture ne bloque jamais l'action métier.
 */
final class Journal
{
    /** Libellé de chaque action (sert aussi de filtre sur la page admin). */
    public const ACTIONS = [
        'connexion' => 'Connexion',
        'connexion_echec' => 'Connexion refusée',
        'deconnexion' => 'Déconnexion',
        'mdp_oublie' => 'Mot de passe oublié',
        'mdp_reinitialise' => 'Mot de passe réinitialisé',
        'mdp_reinitialise_admin' => 'Mot de passe réinitialisé par l\'administration',
        'compte_cree' => 'Compte créé',
        'role_modifie' => 'Rôle modifié',
        'compte_desactive' => 'Compte désactivé',
        'compte_reactive' => 'Compte réactivé',
        'compte_supprime' => 'Compte supprimé',
        'compte_bloque' => 'Compte bloqué (tentatives)',
        'remise_enregistree' => 'Remise du matériel',
        'double_authentification' => 'Double authentification',
        'compte_debloque' => 'Compte débloqué',
        'session_remplacee' => 'Connexion sur un autre appareil',
        'demande_acceptee' => 'Demande acceptée',
        'demande_refusee' => 'Demande refusée',
        'alternative_proposee' => 'Alternative proposée',
        'retour_enregistre' => 'Retour enregistré',
        'amende_payee' => 'Amende payée',
        'prolongation_demandee' => 'Prolongation demandée',
        'prolongation_acceptee' => 'Prolongation acceptée',
        'prolongation_refusee' => 'Prolongation refusée',
        'panne_declaree' => 'Panne déclarée',
        'panne_resolue' => 'Panne résolue',
        'equipement' => 'Équipement modifié',
        'parametres' => 'Paramètres modifiés',
    ];

    public static function noter(string $action, string $description, ?Model $cible = null, ?User $acteur = null): void
    {
        try {
            $acteur ??= auth()->user();
            JournalActivite::create([
                'user_id' => $acteur?->id,
                'action' => $action,
                'description' => mb_strimwidth($description, 0, 480, '…'),
                'cible_type' => $cible ? class_basename($cible) : null,
                'cible_id' => $cible?->getKey(),
                'ip' => request()?->ip(),
            ]);
        } catch (Throwable $e) {
            Log::warning('SupAccess : journal non écrit ('.$action.') — '.$e->getMessage());
        }
    }
}
