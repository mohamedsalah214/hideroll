<?php

namespace App\Support;

class Bytes
{
    public static function format(?int $bytes): string
    {
        if ($bytes === null) {
            return '—';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $value = (float) $bytes;
        $i = 0;

        while ($value >= 1024 && $i < count($units) - 1) {
            $value /= 1024;
            $i++;
        }

        return ($value >= 10 || $i === 0 ? number_format($value) : number_format($value, 1)).' '.$units[$i];
    }
}
