# Système de mails SupAccess : à installer

1. Copier ces fichiers dans le projet (ils remplacent ou complètent les existants).
2. SUPPRIMER (remplacés par le nouveau système) :
   - app/Mail/NotificationMail.php
   - resources/views/emails/notification.blade.php
   - database/migrations/2026_11_15_183700_add_role_to_users_table.php (vide)
3. Lancer : php artisan migrate && php artisan optimize:clear
4. Voir les mails : php artisan mails:apercu          (ouvrir storage/app/apercu-mails/*.html)
   Tester l'envoi : php artisan mails:apercu --envoyer=ton@email.com
5. Retard de plus de 3 jours : php artisan schedule:work doit tourner (la commande reservations:cloturer, déjà planifiée, s'en charge).
   L'IA désactive alors automatiquement le compte du demandeur, le prévient par mail, informe les gestionnaires et alerte l'admin.
   Réactivation : page Admin > Utilisateurs > Réactiver (décision de l'administration).
   Le seuil se règle dans RecommendationService::DELAI_DESACTIVATION_JOURS.
