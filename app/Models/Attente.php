<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Liste d'attente : alerte demandée par un demandeur pour un équipement indisponible sur une période. */
class Attente extends Model
{
    protected $fillable = ['user_id', 'equipement_id', 'quantite', 'date_debut', 'date_fin', 'notifie_at'];

    protected $casts = ['date_debut' => 'datetime', 'date_fin' => 'datetime', 'notifie_at' => 'datetime', 'quantite' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function equipement(): BelongsTo
    {
        return $this->belongsTo(Equipement::class);
    }
}
