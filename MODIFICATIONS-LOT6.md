# SupAccess - modifications (lot 6) : QR codes, double authentification admin, favoris

Extraire ce zip DANS le dossier du projet. Puis :
1. php artisan migrate          (2 migrations : code des équipements + remise, favoris)
2. npm run build   puis  php artisan optimize:clear  puis Ctrl+F5
3. php artisan test

## QR code par équipement
- Chaque équipement reçoit un code court (ex. K7M2P9QX) ; les équipements existants sont renseignés par la migration.
- Gestionnaire > Équipements > « Étiquettes QR » (toutes) ou fiche d'un équipement > « Étiquette QR » : page à imprimer.
- Scanner le QR avec l'appareil photo du téléphone ouvre /scan/<code> :
  gestionnaire = page de remise et de retour (état, amende) ; demandeur = fiche de l'équipement ; admin = tableau de bord.
- Remise : possible 12 h avant le début de la réservation ; le demandeur reçoit un e-mail (preuve de remise). Bouton aussi dans « Demandes ».
- Le QR code est généré dans l'application (aucun paquet à installer). L'adresse utilisée pour imprimer les étiquettes
  doit être joignable par les téléphones (APP_URL / adresse publique).

## Double authentification de l'admin
- Après le mot de passe : code à 6 chiffres envoyé par e-mail (valable 10 min, usage unique, 5 essais, renvoi possible après 60 s).
- Désactivable (déconseillé) : DOUBLE_AUTH_ADMIN=false dans le .env.
- Gestionnaires et demandeurs ne sont pas concernés. L'envoi d'e-mails doit fonctionner pour se connecter en admin.

## Favoris (demandeur)
- Cœur sur chaque carte du catalogue et sur la fiche, filtre « Mes favoris », carte « Mes favoris » sur le tableau de bord.
