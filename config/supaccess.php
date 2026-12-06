<?php

return [
    /*
    | Adresses de connexion du gestionnaire et de l'administrateur.
    | Elles contiennent un segment secret impossible à deviner : /portail/<segment>.
    | Par défaut, le segment est calculé à partir de la clé de l'application (APP_KEY) : unique à chaque installation.
    | Pour choisir le vôtre, définissez PORTAIL_ADMIN et PORTAIL_GESTIONNAIRE dans le fichier .env
    | (une longue suite de lettres et de chiffres, sans espaces). Voir : php artisan portails:afficher
    */
    /*
    | Double authentification des administrateurs : après le mot de passe, un code à 6 chiffres est envoyé par e-mail.
    | Désactivable avec DOUBLE_AUTH_ADMIN=false dans le .env (déconseillé).
    */
    'double_authentification_admin' => env('DOUBLE_AUTH_ADMIN', true),

    /*
    | Notifications push (clés VAPID générées par : php artisan push:cles). Sans clés, le push est simplement désactivé.
    */
    'push' => [
        'public' => env('PUSH_VAPID_PUBLIC_KEY'),
        'private' => env('PUSH_VAPID_PRIVATE_KEY'),
        'sujet' => env('PUSH_VAPID_SUBJECT', 'mailto:admin@supdeco.sn'),
    ],

    /* Mot de passe des comptes de démonstration (DatabaseSeeder). Obligatoire en production. */
    'demo_password' => env('DEMO_PASSWORD'),

    /* Premier administrateur créé en production (voir database/seeders/AdminInitialSeeder.php). */
    'admin_initial' => [
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
        'nom' => env('ADMIN_NAME', 'Direction SUPDECO'),
    ],

    'portails' => [
        'admin' => env('PORTAIL_ADMIN'),
        'gestionnaire' => env('PORTAIL_GESTIONNAIRE'),
    ],
];
