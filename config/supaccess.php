<?php

return [
    /*
    | Adresses de connexion du gestionnaire et de l'administrateur.
    | Elles contiennent un segment secret impossible à deviner : /portail/<segment>.
    | Par défaut, le segment est calculé à partir de la clé de l'application (APP_KEY) : unique à chaque installation.
    | Pour choisir le vôtre, définissez PORTAIL_ADMIN et PORTAIL_GESTIONNAIRE dans le fichier .env
    | (une longue suite de lettres et de chiffres, sans espaces). Voir : php artisan portails:afficher
    */
    'portails' => [
        'admin' => env('PORTAIL_ADMIN'),
        'gestionnaire' => env('PORTAIL_GESTIONNAIRE'),
    ],

    /*
    | Double authentification de l'administrateur : code à 6 chiffres envoyé par e-mail après le mot de passe.
    | Mettre ADMIN_2FA=false dans .env pour la désactiver (ex. si l'envoi d'e-mails ne fonctionne pas encore).
    */
    'double_auth_admin' => env('ADMIN_2FA', true),

    /*
    | Notifications push (navigateur / téléphone). Clés à générer avec : php artisan push:cles
    | Sans clés, les notifications push sont désactivées (la cloche et les e-mails continuent de fonctionner).
    */
    'push' => [
        'public' => env('PUSH_VAPID_PUBLIC_KEY'),
        'private' => env('PUSH_VAPID_PRIVATE_KEY'),
        'sujet' => env('PUSH_VAPID_SUBJECT', 'mailto:admin@supdeco.sn'),
    ],
];
