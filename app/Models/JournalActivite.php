<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalActivite extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'journal_activite';

    protected $fillable = ['user_id', 'action', 'description', 'cible_type', 'cible_id', 'ip'];

    public function acteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }
}
