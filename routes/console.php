<?php

use Illuminate\Support\Facades\Schedule;

// Passage automatique en « Terminée » après la date de fin (cahier des charges, workflow simplifié).
// En local avec Laragon : php artisan schedule:work
Schedule::command('reservations:cloturer')->everyMinute();

// Rappel de retour envoyé la veille de l'échéance (une seule fois par réservation).
Schedule::command('reservations:rappeler')->everyThirtyMinutes();

// Liste d'attente : prévient les demandeurs dont l'équipement s'est libéré (filet de sécurité).
Schedule::command('attente:verifier')->everyFiveMinutes();
