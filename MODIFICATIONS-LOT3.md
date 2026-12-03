# SupAccess - modifications (lot 3)

Extraire ce zip DANS le dossier du projet (les fichiers écrasent les anciens). Ni .env, ni .git, ni base de données.

## À faire à la main (dans l'ordre)
1. `php artisan migrate`            (5 nouvelles migrations : comptes, prolongations, liste d'attente, journal, retour de matériel)
2. `composer require barryvdh/laravel-dompdf`   (facultatif : vrai fichier PDF pour l'export des rapports ;
                                                 sans ce paquet, le bouton ouvre une page prête à « Enregistrer au format PDF »)
3. `npm run build`  puis  `php artisan optimize:clear`  puis Ctrl+F5
4. `php artisan schedule:work`      (laisser tourner : clôture des réservations, rappels de retour, liste d'attente)
5. `php artisan test`

## Corrigé
- Marges / lignes de tableau étirées partout : une classe CSS `.main` (mise en page) écrasait la cellule `td.main` des tableaux.
- Débordement sur téléphone (tableau de bord demandeur) : colonnes de grille qui ne pouvaient pas rétrécir.
- Photos d'équipements : image entière (plus de rognage) sur fond flouté, catalogue et fiche.
- Rapports : nouvelle présentation (graphiques, taux de retard, états au retour, exports CSV et PDF).

## Ajouté
- Suppression de compte (admin) : gestionnaires et demandeurs, ou un admin créé par soi-même ; jamais son propre compte.
- Désactivation d'un compte : confirmation + e-mail à la personne (réactivation aussi).
- Blocage après plusieurs retards : seuil et période réglés dans Paramètres, lié à la recommandation.
- Prolongation : le demandeur demande, le gestionnaire valide ou refuse (onglet « Prolongations »).
- Liste d'attente : « Me prévenir quand c'est disponible » + alerte (notification et e-mail) à la libération.
- Notifications en temps réel (sondage toutes les 8 s, sans recharger la page).
- Mot de passe oublié (e-mail aux couleurs de SupAccess).
- Journal d'activité (admin) : connexions, comptes, décisions, pannes, paramètres.
- Retour du matériel avec son état (bon, abîmé, en panne : une panne est créée automatiquement).
- Rappel automatique la veille du retour (emprunts d'au moins 24 h).
