<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Suasana langit di halaman masuk, Hari Ini, dan Absen, selalu menurut jam WIB server.
 * Batas jam yang sama dipakai public/js/app.js lewat atribut data-sky-hours.
 */
class Sky
{
    /** Jam mulai (WIB) setiap suasana. */
    public const HOURS = ['pagi' => 5, 'siang' => 10, 'sore' => 15, 'malam' => 18];

    public static function period(?CarbonInterface $at = null): string
    {
        $hour = ($at ?? now())->copy()->timezone('Asia/Jakarta')->hour;
        $period = 'malam';

        foreach (self::HOURS as $name => $start) {
            if ($hour >= $start) {
                $period = $name;
            }
        }

        return $period;
    }

    public static function secondsToday(): int
    {
        $now = now('Asia/Jakarta');

        return $now->hour * 3600 + $now->minute * 60 + $now->second;
    }
}
