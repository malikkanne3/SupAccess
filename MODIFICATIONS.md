# SupAccess — modifications (lot 2)

Extraire ce zip DANS le dossier du projet (les fichiers écrasent les anciens).
Ne touche ni à ton .env, ni à .git, ni à la base de données.

## Ce qui change
1. Demandeur : plus aucun stock, panne ni état dans le catalogue, la fiche, le formulaire, le tableau de bord ni les messages d'erreur.
   Il sait seulement si sa demande est possible sur la période choisie.
2. Calendriers : « Mon calendrier » (demandeur : ses réservations acceptées ou refusées) et calendrier global complet (gestionnaire).
   Un clic sur une réservation ouvre ses détails complets.
3. Trois portails de connexion : /connexion (demandeur), /gestionnaire/connexion, /admin/connexion.
   Chaque portail n'accepte que les comptes de son rôle ; 5 essais ratés par minute maximum ; déconnexion vers le portail du rôle.
4. Pages de connexion distinctes (demandeur bleu, gestionnaire vert d'eau avec planning, admin violet). Pas de « créer un compte » pour gestionnaire et admin.
5. Bouton Déconnexion rouge pour les trois rôles.

## À faire à la main
- Supprimer database/migrations/2026_11_15_183700_add_role_to_users_table.php (migration vide)
- npm run build   puis   php artisan optimize:clear   puis Ctrl+F5
- php artisan test --filter=RolesAccessTest
