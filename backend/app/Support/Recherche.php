<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Recherche texte insensible à la casse (MySQL, PostgreSQL, SQLite).
 * Les caractères % et _ saisis par l'utilisateur sont traités littéralement.
 * $colonnes doivent être écrites dans le code (jamais une saisie utilisateur).
 */
class Recherche
{
    public static function motif(string $terme): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(trim($terme))).'%';
    }

    /**
     * @param  list<string>  $colonnes
     */
    public static function appliquer(Builder|Relation $query, array $colonnes, string $terme): Builder|Relation
    {
        $motif = self::motif($terme);

        return $query->where(function (Builder $q) use ($colonnes, $motif) {
            foreach ($colonnes as $colonne) {
                $q->orWhereRaw("LOWER({$colonne}) LIKE ? ESCAPE '!'", [$motif]);
            }
        });
    }
}
