<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Appareil abonné aux notifications push (clés fournies par le navigateur). */
class AbonnementPush extends Model
{
    protected $table = 'abonnements_push';

    protected $fillable = ['user_id', 'endpoint', 'endpoint_hash', 'p256dh', 'auth', 'appareil'];

    protected $hidden = ['p256dh', 'auth'];

    public static function empreinte(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
