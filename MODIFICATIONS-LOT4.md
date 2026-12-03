# SupAccess - modifications (lot 4)

Extraire ce zip DANS le dossier du projet. Puis :
1. php artisan migrate            (2 migrations : sécurité de connexion, amendes)
2. npm run build  puis  php artisan optimize:clear  puis Ctrl+F5
3. php artisan test

## Ajouté
- Logo du menu cliquable (retour au tableau de bord) pour les 3 rôles.
- Photo obligatoire à la création d'un compte (inscription demandeur et création par l'admin). Les comptes existants sans photo ne sont pas touchés.
- Amendes : 500 FCFA par jour de retard, 5000 FCFA pour un matériel abîmé. Montants réglables dans Paramètres, affichés dans les règles
  d'emprunt du formulaire de réservation, calculés au retour (visibles par le demandeur et le gestionnaire, et dans les rapports).
- Mail au demandeur quand le gestionnaire enregistre le retour (état constaté + amende éventuelle).
- Blocage après 5 échecs de connexion (demandeur, gestionnaire, et admin dès qu'il y a au moins 2 admins) : mail de réinitialisation,
  déblocage par la réinitialisation du mot de passe ou par l'admin (bouton « Débloquer »).
- Une seule session par compte : une nouvelle connexion ferme la précédente et envoie un mail (3 rôles).
- Photo de l'équipement à côté de son nom dans toute l'application et dans les e-mails (sauf notifications dans l'application).
  Des miniatures légères sont créées automatiquement (extension PHP GD).
