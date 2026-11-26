<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Expressions SQL de date compatibles MySQL/MariaDB, PostgreSQL et SQLite (tests).
 * $colonne doit être un nom de colonne écrit dans le code, jamais une saisie utilisateur.
 */
class SqlDate
{
    public static function annee(string $colonne, ?string $driver = null): string
    {
        return match ($driver ?? self::driver()) {
            'pgsql' => "EXTRACT(YEAR FROM {$colonne})::integer",
            'sqlite' => "CAST(strftime('%Y', {$colonne}) AS INTEGER)",
            default => "YEAR({$colonne})",
        };
    }

    public static function mois(string $colonne, ?string $driver = null): string
    {
        return match ($driver ?? self::driver()) {
            'pgsql' => "EXTRACT(MONTH FROM {$colonne})::integer",
            'sqlite' => "CAST(strftime('%m', {$colonne}) AS INTEGER)",
            default => "MONTH({$colonne})",
        };
    }

    public static function driver(): string
    {
        return DB::connection()->getDriverName();
    }
}
