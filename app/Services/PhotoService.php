<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Photo de profil : enregistrement (en remplaçant l'ancienne) et suppression. */
class PhotoService
{
    public const REGLES = ['image', 'mimes:jpg,jpeg,png,webp', 'max:3072'];

    public const MESSAGES = [
        'photo.image' => 'Le fichier doit être une image.',
        'photo.mimes' => 'La photo doit être au format JPG, PNG ou WebP.',
        'photo.max' => 'La photo ne doit pas dépasser 3 Mo.',
        'photo.uploaded' => 'La photo n\'a pas pu être envoyée (3 Mo maximum).',
    ];

    public function enregistrer(User $user, UploadedFile $fichier): void
    {
        $ancienne = $user->photo;
        $user->update(['photo' => $fichier->store('photos', 'public')]);

        if ($ancienne) {
            Storage::disk('public')->delete($ancienne);
        }
    }

    public function supprimer(User $user): void
    {
        if ($user->photo) {
            Storage::disk('public')->delete($user->photo);
            $user->update(['photo' => null]);
        }
    }
}
