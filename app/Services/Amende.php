<?php

namespace App\Services;

use App\Models\Parametre;
use App\Models\Reservation;
use Carbon\Carbon;

/**
 * Amendes (FCFA), tarifs réglés par l'admin dans « Paramètres » :
 *  - retard : tarif × nombre de jours de retard (tout jour commencé compte, après 1 h de tolérance) ;
 *  - matériel endommagé : forfait unique (état « abîmé » constaté au retour).
 */
final class Amende
{
    public const TOLERANCE_MINUTES = 60;

    public static function parJourRetard(): int
    {
        return max(0, (int) Parametre::valeur(Parametre::AMENDE_RETARD_JOUR, 500));
    }

    public static function dommage(): int
    {
        return max(0, (int) Parametre::valeur(Parametre::AMENDE_DOMMAGE, 5000));
    }

    /** Jours de retard commencés, en comptant jusqu'à $retour (ou maintenant). */
    public static function joursRetard(Carbon $fin, ?Carbon $retour = null): int
    {
        $minutes = $fin->diffInMinutes($retour ?? now(), false);

        return $minutes <= self::TOLERANCE_MINUTES ? 0 : (int) ceil($minutes / 1440);
    }

    /** @return array{jours: int, retard: int, dommage: int, total: int} */
    public static function pourRetour(Reservation $r, ?string $etat = null, ?Carbon $retour = null): array
    {
        $jours = self::joursRetard($r->date_fin, $retour ?? $r->rendu_at ?? now());
        $retard = $jours * self::parJourRetard();
        $dommage = ($etat ?? $r->etat_retour) === 'ABIME' ? self::dommage() : 0;

        return ['jours' => $jours, 'retard' => $retard, 'dommage' => $dommage, 'total' => $retard + $dommage];
    }

    /** Amende de retard qui court tant que le matériel n'est pas rendu (réservation « Terminée »). */
    public static function enCours(Reservation $r): int
    {
        return $r->statut === Reservation::TERMINEE ? self::joursRetard($r->date_fin) * self::parJourRetard() : 0;
    }

    public static function format(int $montant): string
    {
        return number_format($montant, 0, ',', "\u{202F}").' FCFA';
    }
}
