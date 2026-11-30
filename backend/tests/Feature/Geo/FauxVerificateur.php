<?php

namespace Tests\Feature\Geo;

use App\Contracts\VerificateurMmdb;
use RuntimeException;

/** Vérificateur de test : accepte tout fichier qui commence par FAKEMMDB. */
class FauxVerificateur implements VerificateurMmdb
{
    public function verifier(string $chemin): array
    {
        if (! str_starts_with((string) file_get_contents($chemin, false, null, 0, 8), 'FAKEMMDB')) {
            throw new RuntimeException('Fichier illisible ou invalide : en-tête incorrect.');
        }

        return ['type' => 'DBIP-City-Lite', 'construit_le' => '2026-11-01', 'noeuds' => 123456];
    }
}
