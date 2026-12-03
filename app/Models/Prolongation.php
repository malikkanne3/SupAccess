<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Demande de prolongation d'une réservation acceptée : le demandeur demande, le gestionnaire valide. */
class Prolongation extends Model
{
    public const EN_ATTENTE = 'EN_ATTENTE';
    public const ACCEPTEE = 'ACCEPTEE';
    public const REFUSEE = 'REFUSEE';
    public const ANNULEE = 'ANNULEE';

    protected $fillable = ['reservation_id', 'user_id', 'nouvelle_fin', 'motif', 'statut', 'motif_refus', 'gestionnaire_id', 'traitee_at'];

    protected $casts = ['nouvelle_fin' => 'datetime', 'traitee_at' => 'datetime'];

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function demandeur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function gestionnaire(): BelongsTo
    {
        return $this->belongsTo(User::class, 'gestionnaire_id')->withTrashed();
    }

    public function dto(): array
    {
        return [
            'id' => $this->id,
            'statut' => $this->statut,
            'nouvelle_fin' => $this->nouvelle_fin->format('Y-m-d H:i:s'),
            'motif' => $this->motif,
            'motif_refus' => $this->motif_refus,
            'created_at' => $this->created_at?->format('Y-m-d H:i:s'),
        ];
    }
}
