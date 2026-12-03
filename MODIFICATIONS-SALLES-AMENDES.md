# Règle des salles et paiement des amendes

À extraire à la racine du projet (les fichiers existants sont remplacés), puis :
`php artisan migrate`, `npm run build`, `php artisan test`.

## 1. Salles : 3 jours maximum
- Une réservation de salle ne peut pas dépasser 3 jours (message sur la date de fin).
- Une salle = équipement dont la catégorie commence par « Salle » (ex. « Salles »).
- Valeur modifiable via le paramètre `duree_max_salles_jours` (3 par défaut, pas encore dans l'écran Admin).
- La durée max générale (7 jours) reste valable pour les autres équipements.

## 2. Amendes : réservation bloquée tant qu'elles ne sont pas payées
- Migration : colonne `reservations.amende_payee_at`. Une amende > 0 sans date de paiement est « impayée ».
- Un demandeur avec une amende impayée ne peut pas réserver, même s'il lui reste des réservations actives dans sa limite.
- Gestionnaire : bouton « Amende payée » sur les réservations rendues avec amende, et nouvel onglet « Amendes impayées » avec compteur. Le demandeur reçoit une notification.
- Demandeur : « Mes réservations » indique si l'amende est payée ; le formulaire de réservation rappelle les règles et le montant impayé.

## À savoir
- Après la migration, les amendes déjà enregistrées comptent comme impayées.
- Seules les amendes enregistrées au retour comptent ; le retard « en cours » (matériel pas encore rendu) ne bloque pas.

## Fichiers
Migration `2026_12_01_100000_...`, modèles `Parametre`, `Equipement`, `Reservation`, `ReservationService`, `GestionReservationController`, `ReservationController`, `routes/web.php`, pages Vue `Form`, `Mes`, `Gestion`, test `tests/Feature/SallesEtAmendesTest.php`.
