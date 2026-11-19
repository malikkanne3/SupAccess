# Lot UX : photo de profil, thèmes par rôle, responsivité, filtres, retour

1. Extraire ce zip DANS le dossier du projet (remplace/ajoute les fichiers).
2. php artisan migrate            (colonne users.photo)
3. php artisan storage:link       (une seule fois : nécessaire pour AFFICHER les photos et les images d'équipements)
4. npm run build                  (ou npm run dev) puis php artisan optimize:clear, et Ctrl+F5 dans le navigateur
5. php artisan test

Photo à l'inscription facultative : pour la rendre obligatoire, dans AuthController::register remplacer
'photo' => ['nullable', ...] par 'photo' => ['required', ...].
