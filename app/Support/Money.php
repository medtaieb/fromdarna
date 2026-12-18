<?php

namespace App\Support;

/** Les montants sont stockés en millimes (entier) : 1 TND = 1 000 millimes. */
class Money
{
    public static function tnd(int $millimes): string
    {
        $currency = app()->getLocale() === 'ar' ? 'د.ت' : 'TND';

        return number_format($millimes / 1000, 3, ',', ' ') . ' ' . $currency;
    }

    /**
     * Analyse intelligente d'une saisie de prix en Tunisie :
     * - Si l'utilisateur saisit "12500" (en millimes) -> 12 500 millimes (12.500 TND)
     * - Si l'utilisateur saisit "12.500", "12,500" ou "12.5" (en Dinars) -> 12 500 millimes
     * - Si l'utilisateur saisit "12" (en Dinars) -> 12 000 millimes
     */
    public static function parseToMillimes(string|float|int|null $input): int
    {
        if ($input === null || $input === '') {
            return 0;
        }

        // Nettoyage des espaces et conversion des virgules en points
        $clean = trim(str_replace([' ', ','], ['', '.'], (string) $input));
        $val = (float) $clean;

        if ($val <= 0) {
            return 0;
        }

        // Si la saisie ne contient pas de point décimal et est >= 100 (ex: 12500, 8500, 1500)
        // c'est qu'elle a été tapée directement en millimes
        if (!str_contains($clean, '.') && $val >= 100) {
            return (int) round($val);
        }

        // Sinon, c'est exprimé en Dinars (ex: 12.500, 12.5, 8, 0.900) -> on multiplie par 1000
        return (int) round($val * 1000);
    }
}
