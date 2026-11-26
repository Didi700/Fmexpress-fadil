<?php

namespace Tests\Unit;

use App\Models\Envoi;
use App\Support\SqlDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SqlDateTest extends TestCase
{
    use RefreshDatabase;

    public function test_expressions_par_driver(): void
    {
        $cas = [
            'mysql' => ['YEAR(created_at)', 'MONTH(created_at)'],
            'mariadb' => ['YEAR(created_at)', 'MONTH(created_at)'],
            'pgsql' => ['EXTRACT(YEAR FROM created_at)::integer', 'EXTRACT(MONTH FROM created_at)::integer'],
            'sqlite' => ["CAST(strftime('%Y', created_at) AS INTEGER)", "CAST(strftime('%m', created_at) AS INTEGER)"],
        ];

        foreach ($cas as $driver => [$annee, $mois]) {
            $this->assertSame($annee, SqlDate::annee('created_at', $driver), $driver);
            $this->assertSame($mois, SqlDate::mois('created_at', $driver), $driver);
        }
    }

    public function test_regroupement_reel_sur_sqlite(): void
    {
        $this->assertSame('sqlite', SqlDate::driver());

        Envoi::factory()->create(['created_at' => '2025-12-31 23:00:00', 'prix_total' => 10]);
        Envoi::factory()->create(['created_at' => '2026-01-05 10:00:00', 'prix_total' => 20]);
        Envoi::factory()->create(['created_at' => '2026-01-20 10:00:00', 'prix_total' => 30]);

        $annee = SqlDate::annee('created_at');
        $mois = SqlDate::mois('created_at');

        $lignes = Envoi::query()
            ->selectRaw("{$annee} as annee, {$mois} as mois, SUM(prix_total) as revenu, COUNT(*) as n")
            ->groupByRaw("{$annee}, {$mois}")
            ->orderByRaw("{$annee}, {$mois}")
            ->get();

        $this->assertCount(2, $lignes);
        $this->assertSame([2025, 12, 1], [(int) $lignes[0]->annee, (int) $lignes[0]->mois, (int) $lignes[0]->n]);
        $this->assertSame([2026, 1, 2], [(int) $lignes[1]->annee, (int) $lignes[1]->mois, (int) $lignes[1]->n]);
        $this->assertEquals(50, $lignes[1]->revenu);
    }
}
