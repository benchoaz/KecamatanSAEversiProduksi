<?php

namespace App\Support;

final class PhoneNormalizer
{
    /**
     * Normalisasi nomor telepon Indonesia menjadi format 628xxx (atau +628xxx).
     */
    public static function toIndonesian(?string $raw, bool $withPlus = false): string
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $raw) ?? '';
        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (! str_starts_with($digits, '62')) {
            $digits = '62'.$digits;
        }

        return $withPlus ? '+'.$digits : $digits;
    }

    /**
     * Ambil variasi format nomor (628xxx, 08xxx, +628xxx) untuk query pencocokan DB.
     *
     * @return array<int, string>
     */
    public static function variants(?string $raw): array
    {
        $norm = self::toIndonesian($raw);
        if ($norm === '') {
            return [];
        }

        $local = str_starts_with($norm, '62') ? '0'.substr($norm, 2) : $norm;

        return array_values(array_unique([$norm, $local, '+'.$norm]));
    }
}
