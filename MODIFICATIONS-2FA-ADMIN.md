# Double authentification de l'administrateur

À extraire à la racine du projet (les fichiers existants sont remplacés), puis :
`php artisan migrate`, `npm run build`, `php artisan test`.
Extraire d'abord `supaccess-salles-amendes.zip` s'il ne l'est pas déjà : `routes/web.php` contient aussi la route des amendes.

## Fonctionnement
1. L'administrateur saisit son e-mail et son mot de passe sur son portail.
2. S'ils sont corrects, il n'est PAS connecté : un code à 6 chiffres lui est envoyé par e-mail et la page « Vérification en deux étapes » s'affiche.
3. Le bon code ouvre le tableau de bord. Les autres rôles (demandeur, gestionnaire) se connectent comme avant.

## Sécurité
- Code valable 10 minutes, utilisable une seule fois, stocké haché (jamais en clair en base).
- 5 essais maximum, puis le code est annulé et il faut se reconnecter.
- Renvoi du code possible après 60 secondes. Limites de débit sur les routes /verification.
- Pas de « se souvenir de moi » pour l'administrateur : le code est exigé à chaque connexion.
- Les tentatives sont inscrites au journal d'activité (code envoyé, code incorrect, connexion).
- Si l'e-mail ne peut pas partir, l'administrateur en est informé et le code est annulé.

## Réglage
`ADMIN_2FA=true` dans `.env` (par défaut). Mettre `false` pour désactiver, par exemple tant que l'envoi d'e-mails n'est pas configuré.
Avec `MAIL_MAILER=log` (développement), le code est écrit dans `storage/logs/laravel.log`.

## Fichiers
Migration `2026_12_01_110000_...` (4 colonnes sur `users`), `DoubleAuthentification` (service), `DoubleAuthController`, `AuthController`, `User`, `CourrielFactory` (e-mail du code), gabarit `emails/supaccess.blade.php` (affichage du code), page `Auth/Verification.vue`, `routes/web.php`, `config/supaccess.php`, `.env.example`, test `DoubleAuthAdminTest`.
