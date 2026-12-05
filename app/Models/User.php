<?php

namespace App\Models;

use App\Services\CourrielFactory;
use App\Services\Notifier;
use App\Services\Portails;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Classe User du diagramme. Demandeur, Gestionnaire et Admin sont des rôles (héritage → colonne `role`).
 */
class User extends Authenticatable
{
    use SoftDeletes;

    public const DEMANDEUR = 'demandeur';
    public const GESTIONNAIRE = 'gestionnaire';
    public const ADMIN = 'admin';
    public const ROLES = [self::DEMANDEUR, self::GESTIONNAIRE, self::ADMIN];

    protected $fillable = ['name', 'email', 'password', 'role', 'service', 'photo', 'actif', 'created_by'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'actif' => 'boolean',
        'bloque_at' => 'datetime',
        'derniere_activite_at' => 'datetime',
    ];

    

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class, 'user_id');
    }

    public function reservationsTraitees(): HasMany
    {
        return $this->hasMany(Reservation::class, 'gestionnaire_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class)->latest();
    }

    /** URL publique de la photo (chemin relatif : indépendant de APP_URL). Nécessite `php artisan storage:link`. */
    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo ? '/storage/'.ltrim($this->photo, '/') : null;
    }

    public function getInitialesAttribute(): string
    {
        $mots = preg_split('/\s+/', trim($this->name));
        $i = mb_substr($mots[0] ?? '', 0, 1);
        if (count($mots) > 1) {
            $i .= mb_substr(end($mots), 0, 1);
        }
        return mb_strtoupper($i);
    }

    /** Page de connexion propre à chaque rôle (un portail par rôle). */
    public static function urlConnexion(?string $role): string
    {
        return Portails::url($role);
    }

    /** Équipements mis en favoris (demandeur). */
    public function favoris(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Equipement::class, 'favoris', 'user_id', 'equipement_id')->withTimestamps();
    }

    /**
     * Règle de suppression : un admin peut supprimer les gestionnaires et les demandeurs,
     * mais un compte admin seulement s'il l'a créé lui-même. Jamais son propre compte.
     */
    public function peutEtreSupprimePar(User $admin): bool
    {
        if ($this->id === $admin->id) {
            return false;
        }

        return $this->role !== self::ADMIN || (int) $this->created_by === $admin->id;
    }

    /** Mail de réinitialisation aux couleurs de SupAccess (remplace la notification Laravel, qui est en anglais). */
    public function sendPasswordResetNotification($token): void
    {
        $lien = url('/reinitialiser-mot-de-passe/'.$token).'?email='.urlencode($this->email);
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        Notifier::courriel($this, CourrielFactory::motDePasseOublie($this, $lien, $minutes));
    }

    public function aRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /** Réservations qui comptent dans la limite : tant que l'équipement n'est pas « rendu », il compte. */
    public function reservationsActives(?int $exclureId = null)
    {
        return $this->reservations()
            ->whereIn('statut', Reservation::ACTIVES)
            ->when($exclureId, fn ($q) => $q->where('id', '!=', $exclureId));
    }
}
