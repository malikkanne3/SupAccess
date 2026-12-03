<?php

namespace App\Services;

use App\Models\User;

/**
 * Adresses de connexion par rôle. Le demandeur garde /connexion (publique) ; le gestionnaire et l'administrateur
 * ont une adresse secrète : /portail/<segment>. Aucune page publique ne la mentionne, aucune redirection ne la révèle
 * à un visiteur, et les anciennes adresses (/admin/connexion, /gestionnaire/connexion) n'existent plus (erreur 404).
 */
final class Portails
{
    public static function segment(string $role): string
    {
        $choisi = trim((string) config("supaccess.portails.{$role}"), "/ \t\n\r");
        if ($choisi !== '') {
            return $choisi;
        }

        // Par défaut : 24 caractères tirés de la clé de l'application, différents pour chaque rôle.
        return substr(hash_hmac('sha256', 'portail-'.$role, (string) config('app.key')), 0, 24);
    }

    public static function url(?string $role): string
    {
        return in_array($role, [User::ADMIN, User::GESTIONNAIRE], true) ? '/portail/'.self::segment($role) : '/connexion';
    }
}
