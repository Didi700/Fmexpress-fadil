<?php

namespace Tests\Unit;

use App\Services\PricingService;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PricingServiceTest extends TestCase
{
    private PricingService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PricingService();
    }

    /** @return array<string, array{string, int, float, float}> */
    public static function categories(): array
    {
        return [
            'téléphone ×2 (forfait)' => ['TELEPHONE', 2, 1.0, 120.0],
            'montre ×1 (forfait)' => ['MONTRE', 1, 0.3, 40.0],
            'écouteurs ×3 (forfait)' => ['ECOUTEURS', 3, 0.5, 135.0],
            'appareil photo ×1 (forfait)' => ['APPAREIL_PHOTO', 1, 1.2, 100.0],
            'ordinateur portable 2,5 kg' => ['ORDINATEUR_PORTABLE', 1, 2.5, 87.5],
            'ordinateur bureau 10 kg' => ['ORDINATEUR_BUREAU', 1, 10.0, 400.0],
            'console 4 kg' => ['CONSOLE_JEU', 1, 4.0, 160.0],
            'standard 3,33 kg' => ['STANDARD', 1, 3.33, 49.95],
            'document 0,5 kg' => ['DOCUMENT', 1, 0.5, 5.0],
        ];
    }

    #[DataProvider('categories')]
    public function test_prix_par_categorie(string $categorie, int $quantite, float $poids, float $attendu): void
    {
        $ligne = $this->service->calculerLigne(['categorie' => $categorie, 'quantite' => $quantite, 'poids' => $poids]);

        $this->assertSame($attendu, $ligne['prix_total']);
    }

    public function test_forfait_ignore_le_poids(): void
    {
        $leger = $this->service->calculerLigne(['categorie' => 'TELEPHONE', 'quantite' => 1, 'poids' => 0.2]);
        $lourd = $this->service->calculerLigne(['categorie' => 'TELEPHONE', 'quantite' => 1, 'poids' => 5]);

        $this->assertSame($leger['prix_total'], $lourd['prix_total']);
    }

    public function test_les_prix_envoyes_par_le_client_sont_ignores(): void
    {
        $ligne = $this->service->calculerLigne([
            'categorie' => 'STANDARD', 'quantite' => 1, 'poids' => 2,
            'prix_total' => 1, 'prix_unitaire' => 1, 'prix' => 1,
        ]);

        $this->assertSame(30.0, $ligne['prix_total']);
    }

    public function test_express_sans_assurance(): void
    {
        $r = $this->service->calculerEnvoi([['categorie' => 'STANDARD', 'quantite' => 1, 'poids' => 10]], 'EXPRESS', false, null);

        $this->assertSame(150.0, $r['prix_base']);
        $this->assertSame(0.0, $r['prix_assurance']);
        $this->assertSame(150.0, $r['prix_total']);
        $this->assertSame(10.0, $r['poids_kg']);
    }

    public function test_urgente_multiplie_par_1_5(): void
    {
        $r = $this->service->calculerEnvoi([['categorie' => 'STANDARD', 'quantite' => 1, 'poids' => 10]], 'URGENTE', false, null);

        $this->assertSame(225.0, $r['prix_base']);
    }

    public function test_assurance_2_pourcent_non_multipliee_par_le_mode(): void
    {
        $r = $this->service->calculerEnvoi([['categorie' => 'STANDARD', 'quantite' => 1, 'poids' => 10]], 'URGENTE', true, 500);

        $this->assertSame(10.0, $r['prix_assurance']);
        $this->assertSame(235.0, $r['prix_total']);
    }

    public function test_plusieurs_articles_sont_additionnes(): void
    {
        $r = $this->service->calculerEnvoi([
            ['categorie' => 'TELEPHONE', 'quantite' => 2, 'poids' => 0.5],
            ['categorie' => 'DOCUMENT', 'quantite' => 1, 'poids' => 1],
        ], 'EXPRESS', false, null);

        $this->assertSame(130.0, $r['prix_base']);
        $this->assertSame(1.5, $r['poids_kg']);
        $this->assertCount(2, $r['lignes']);
    }

    public function test_assurance_sans_valeur_declaree_est_refusee(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->calculerEnvoi([['categorie' => 'DOCUMENT', 'quantite' => 1, 'poids' => 1]], 'EXPRESS', true, null);
    }

    public function test_assurance_avec_valeur_zero_est_refusee(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->calculerEnvoi([['categorie' => 'DOCUMENT', 'quantite' => 1, 'poids' => 1]], 'EXPRESS', true, 0);
    }

    public function test_categorie_inconnue(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->calculerLigne(['categorie' => 'BIJOUX', 'quantite' => 1, 'poids' => 1]);
    }

    public function test_mode_inconnu(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->calculerEnvoi([['categorie' => 'DOCUMENT', 'quantite' => 1, 'poids' => 1]], 'BATEAU', false, null);
    }

    public function test_poids_nul_ou_negatif_refuse(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->calculerLigne(['categorie' => 'DOCUMENT', 'quantite' => 1, 'poids' => 0]);
    }
}
