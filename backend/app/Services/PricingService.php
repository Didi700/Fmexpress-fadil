<?php

namespace App\Services;

use InvalidArgumentException;

class PricingService
{
    /**
     * Calcule le prix d'une ligne à partir de la config serveur.
     * Les prix éventuellement envoyés par le client sont ignorés.
     *
     * @param  array{categorie: string, quantite: int, poids: float|int|string, description?: string|null}  $article
     * @return array{
     *     categorie_produit: string,
     *     quantite: int,
     *     poids_unitaire: float,
     *     poids_total: float,
     *     prix_unitaire: float,
     *     prix_total: float,
     *     description: string|null
     * }
     */
    public function calculerLigne(array $article): array
    {
        $categorie = $article['categorie'] ?? null;
        $config = config('fmexpress.categories.'.$categorie);

        if (! is_array($config)) {
            throw new InvalidArgumentException("Catégorie d'article inconnue : {$categorie}");
        }

        $quantite = max(1, (int) ($article['quantite'] ?? 1));
        $poidsTotal = round((float) ($article['poids'] ?? 0), 2);

        if ($poidsTotal <= 0) {
            throw new InvalidArgumentException('Le poids de chaque article doit être supérieur à 0.');
        }

        $tarif = (float) $config['prix'];

        if ($config['forfait']) {
            $prixUnitaire = $tarif;
            $prixTotal = round($tarif * $quantite, 2);
        } else {
            $prixUnitaire = $tarif;
            $prixTotal = round($poidsTotal * $tarif, 2);
        }

        return [
            'categorie_produit' => $categorie,
            'quantite' => $quantite,
            'poids_unitaire' => round($poidsTotal / $quantite, 2),
            'poids_total' => $poidsTotal,
            'prix_unitaire' => $prixUnitaire,
            'prix_total' => $prixTotal,
            'description' => $article['description'] ?? ($config['label'] ?? null),
        ];
    }

    /**
     * Calcule le tarif complet d'un nouvel envoi (jamais des envois existants).
     *
     * @param  list<array<string, mixed>>  $articles
     * @return array{lignes: list<array<string, mixed>>, poids_kg: float, prix_base: float, prix_assurance: float, prix_total: float}
     */
    public function calculerEnvoi(array $articles, string $modeLivraison, bool $assurance, ?float $valeurDeclaree): array
    {
        $mode = config('fmexpress.modes_livraison.'.$modeLivraison);

        if (! is_array($mode)) {
            throw new InvalidArgumentException("Mode de livraison inconnu : {$modeLivraison}");
        }

        $lignes = [];
        $prixArticles = 0.0;
        $poidsKg = 0.0;

        foreach ($articles as $article) {
            $ligne = $this->calculerLigne($article);
            $prixArticles += $ligne['prix_total'];
            $poidsKg += $ligne['poids_total'];
            $lignes[] = $ligne;
        }

        $prixBase = round($prixArticles * (float) $mode['multiplicateur'], 2);
        if ($assurance && ($valeurDeclaree === null || $valeurDeclaree <= 0)) {
            throw new InvalidArgumentException("Une valeur déclarée supérieure à 0 est obligatoire pour l'assurance.");
        }

        $valeur = $valeurDeclaree ?? 0;
        $prixAssurance = $assurance ? round($valeur * (float) config('fmexpress.assurance_taux'), 2) : 0.0;

        return [
            'lignes' => $lignes,
            'poids_kg' => round($poidsKg, 2),
            'prix_base' => $prixBase,
            'prix_assurance' => $prixAssurance,
            'prix_total' => round($prixBase + $prixAssurance, 2),
        ];
    }
}
