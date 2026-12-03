# Notifications push (navigateur / téléphone)

Les utilisateurs reçoivent leurs alertes SupAccess (demande acceptée ou refusée, rappels, amende payée…) même quand l'application est fermée.

## Installation (dans cet ordre)
1. Extraire le zip à la racine du projet (extraire d'abord `supaccess-salles-amendes.zip` et `supaccess-2fa-admin.zip` s'ils ne le sont pas : `routes/web.php`, `config/supaccess.php` et `.env.example` les contiennent aussi).
2. `composer require minishlink/web-push` (extensions PHP requises : curl, mbstring, openssl)
3. `php artisan migrate`
4. `php artisan push:cles` puis copier les 3 lignes affichées dans `.env`
5. `npm run build`
6. Se connecter, ouvrir « Mon profil » : carte « Notifications sur cet appareil » > « Activer », puis « Envoyer une notification de test ».

## À savoir
- HTTPS obligatoire en production (http://localhost accepté pour les essais). Sans HTTPS, le navigateur refuse les notifications.
- Chaque appareil s'active séparément (PC, téléphone). iPhone : ouvrir SupAccess dans Safari > Partager > « Sur l'écran d'accueil », puis activer depuis l'application installée (iOS 16.4 minimum).
- Sans clés dans `.env`, rien ne change : cloche et e-mails continuent de fonctionner.
- Toutes les notifications créées par l'application (`Notifier::envoyer`) partent aussi en push. L'envoi se fait après la réponse HTTP : il ne ralentit jamais une action, et un échec n'en bloque aucune.
- Les appareils désinscrits côté navigateur sont supprimés automatiquement.

## Sécurité
- Seules les adresses des vrais services push (Chrome/Android, Firefox, Safari, Edge) sont acceptées comme abonnement : un utilisateur ne peut pas faire envoyer de requêtes du serveur vers une adresse quelconque.
- On ne peut désabonner que ses propres appareils. La clé privée VAPID reste dans `.env` (ne jamais la publier).
- Changer les clés VAPID oblige chaque utilisateur à réactiver les notifications.

## Fichiers
Migration `abonnements_push`, modèle `AbonnementPush`, `PushService`, `PushController`, commande `push:cles`, `Notifier` (envoi push), `public/sw.js` (service worker), `public/manifest.webmanifest`, `app.blade.php`, `resources/js/push.js`, composant `NotificationsPush.vue`, page `Profil/Edit.vue`, test `NotificationsPushTest`.
