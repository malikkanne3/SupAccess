# SupAccess - modifications (lot 5) : liens de connexion secrets

Extraire ce zip DANS le dossier du projet. Puis :
1. php artisan optimize:clear
2. npm run build   puis Ctrl+F5
3. php artisan portails:afficher      <- affiche les NOUVELLES adresses (à ne donner qu'aux personnes concernées)
4. php artisan test

- Demandeur : /connexion (publique, inchangée).
- Gestionnaire et administrateur : /portail/<segment secret de 24 caractères>, différent pour chaque rôle,
  calculé à partir de APP_KEY (propre à votre installation). Pour choisir le vôtre : PORTAIL_ADMIN=... et
  PORTAIL_GESTIONNAIRE=... dans le .env (longue suite de lettres et chiffres), puis php artisan config:clear.
- Les anciennes adresses /admin/connexion et /gestionnaire/connexion répondent maintenant « 404 ».
- Un visiteur non connecté n'est plus jamais redirigé vers une adresse secrète (il va sur /connexion).
  Le personnel retrouve son portail grâce à un cookie posé sur son navigateur à sa connexion.
- Les pages de portail sont marquées « noindex » (hors moteurs de recherche) ; l'adresse n'est écrite dans aucun fichier public.
- Si vous changez APP_KEY, les adresses par défaut changent aussi.
