<?php

namespace App\Contracts;

interface VerificateurMmdb
{
    /**
     * Vérifie qu'un fichier est une base « City » exploitable.
     *
     * @return array{type: string, construit_le: string|null, noeuds: int}
     *
     * @throws \RuntimeException si le fichier n'est pas valide
     */
    public function verifier(string $chemin): array;
}
