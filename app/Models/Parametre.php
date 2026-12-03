<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Classe Paramètre (gérée par l'Admin). */
class Parametre extends Model
{
    public const LIMITE_RESERVATIONS = 'limite_reservations_actives';
    public const DUREE_MAX_JOURS = 'duree_max_jours';
    /** Durée maximale d'une réservation de salle, en jours (3 par défaut). */
    public const DUREE_MAX_SALLES_JOURS = 'duree_max_salles_jours';
    /** Nombre de retards (dans la fenêtre ci-dessous) à partir duquel un demandeur ne peut plus réserver. 0 = blocage désactivé. */
    public const SEUIL_BLOCAGE_RETARDS = 'seuil_blocage_retards';
    public const FENETRE_RETARDS_JOURS = 'fenetre_retards_jours';
    /** Amendes en FCFA : par jour de retard, et forfait pour un matériel endommagé. */
    public const AMENDE_RETARD_JOUR = 'amende_retard_jour';
    public const AMENDE_DOMMAGE = 'amende_dommage';

    protected $fillable = ['cle', 'valeur', 'user_id'];

    public static function valeur(string $cle, $defaut = null)
    {
        return static::where('cle', $cle)->value('valeur') ?? $defaut;
    }

    public static function definir(string $cle, $valeur, ?int $userId = null): void
    {
        static::updateOrCreate(['cle' => $cle], ['valeur' => (string) $valeur, 'user_id' => $userId]);
    }
}
