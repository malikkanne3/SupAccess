<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Miniatures d'équipements (200 px max, JPEG léger) pour les listes, les tableaux et les e-mails.
 * Créées à la demande avec GD, puis mises en cache sur le disque « public ». Si GD manque : image d'origine.
 */
final class PhotoThumbs
{
    private const COTE = 200;

    /** Chemin relatif de la miniature (ou de l'original en repli). */
    public static function chemin(?string $image): ?string
    {
        if (! $image || ! Storage::disk('public')->exists($image)) {
            return null;
        }

        $miniature = 'miniatures/'.md5($image.self::COTE).'.jpg';
        if (Storage::disk('public')->exists($miniature)) {
            return $miniature;
        }

        try {
            if (! function_exists('imagecreatefromstring')) {
                return $image;
            }
            $source = @imagecreatefromstring(Storage::disk('public')->get($image));
            if (! $source) {
                return $image;
            }
            [$l, $h] = [imagesx($source), imagesy($source)];
            $echelle = min(1, self::COTE / max($l, $h));
            $nl = max(1, (int) round($l * $echelle));
            $nh = max(1, (int) round($h * $echelle));

            $cible = imagecreatetruecolor($nl, $nh);
            imagefill($cible, 0, 0, imagecolorallocate($cible, 255, 255, 255));   // fond blanc (PNG transparents)
            imagecopyresampled($cible, $source, 0, 0, 0, 0, $nl, $nh, $l, $h);

            ob_start();
            imagejpeg($cible, null, 82);
            Storage::disk('public')->put($miniature, (string) ob_get_clean());

            return $miniature;
        } catch (Throwable $e) {
            report($e);

            return $image;
        }
    }

    public static function url(?string $image): ?string
    {
        $c = self::chemin($image);

        return $c ? Storage::disk('public')->url($c) : null;
    }

    /** Chemin absolu sur le disque (pour l'intégrer dans un e-mail). */
    public static function absolu(?string $image): ?string
    {
        $c = self::chemin($image);

        return $c ? Storage::disk('public')->path($c) : null;
    }
}
