<?php

namespace App\Services;

use App\Contracts\VerificateurMmdb;
use GeoIp2\Database\Reader;
use RuntimeException;
use Throwable;

/** Vérification réelle : métadonnées de la base + une recherche d'IP publique connue. */
class ReaderVerificateur implements VerificateurMmdb
{
    public function verifier(string $chemin): array
    {
        try {
            $reader = new Reader($chemin);
            $meta = $reader->metadata();

            if (stripos($meta->databaseType, 'city') === false) {
                throw new RuntimeException("Type de base inattendu : « {$meta->databaseType} » (une base City est attendue).");
            }

            if ($meta->nodeCount < 1000) {
                throw new RuntimeException('Base anormalement petite : fichier incomplet ou corrompu.');
            }

            // Recherche réelle par le même chemin de code que l'application (8.8.8.8 : IP publique connue)
            $test = $reader->city('8.8.8.8');

            if ($test->country->isoCode === null) {
                throw new RuntimeException('La recherche de test (8.8.8.8) ne renvoie aucun pays.');
            }

            $reader->close();

            return [
                'type' => $meta->databaseType,
                'construit_le' => $meta->buildEpoch ? date('Y-m-d', $meta->buildEpoch) : null,
                'noeuds' => (int) $meta->nodeCount,
            ];
        } catch (RuntimeException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new RuntimeException('Fichier illisible ou invalide : '.$e->getMessage(), 0, $e);
        }
    }
}
