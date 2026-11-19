<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Mail unique de SupAccess. Le contenu vient de CourrielFactory ; l'apparence suit le rôle du destinataire,
 * comme les portails de connexion : demandeur = bleu, gestionnaire = vert d'eau, administrateur = violet.
 */
class SupAccessMail extends Mailable
{
    public const THEMES = [
        User::DEMANDEUR => [
            'espace' => 'Espace demandeur', 'role_libelle' => 'demandeur',
            'fond' => '#f0f4fb', 'ligne' => '#dbe5f7', 'accent' => '#1565d8',
            'bande_1' => '#0d2f78', 'bande_2' => '#061230',
            'bouton' => '#1565d8', 'bouton_haut' => '#3b8cf0',
            'pastille_bg' => '#e4eeff', 'pastille_txt' => '#0f4db0',
        ],
        User::GESTIONNAIRE => [
            'espace' => 'Espace gestionnaire', 'role_libelle' => 'gestionnaire',
            'fond' => '#edf6f5', 'ligne' => '#cfe6e3', 'accent' => '#0f766e',
            'bande_1' => '#075a63', 'bande_2' => '#04222b',
            'bouton' => '#0f766e', 'bouton_haut' => '#17a79a',
            'pastille_bg' => '#d9f3f0', 'pastille_txt' => '#0f5f5a',
        ],
        User::ADMIN => [
            'espace' => 'Espace administration', 'role_libelle' => 'administrateur',
            'fond' => '#f1eef9', 'ligne' => '#ddd3f3', 'accent' => '#6d28d9',
            'bande_1' => '#2b1670', 'bande_2' => '#0d0626',
            'bouton' => '#6d28d9', 'bouton_haut' => '#8b5cf6',
            'pastille_bg' => '#ece4ff', 'pastille_txt' => '#4c1fa8',
        ],
    ];

    public function __construct(
        public string $nom,
        public string $role,
        public array $contenu,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->contenu['objet'] ?? 'SupAccess : nouvelle notification');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.supaccess',
            with: [
                'nom' => $this->nom,
                'c' => $this->contenu,
                'theme' => self::THEMES[$this->role] ?? self::THEMES[User::DEMANDEUR],
            ],
        );
    }
}
