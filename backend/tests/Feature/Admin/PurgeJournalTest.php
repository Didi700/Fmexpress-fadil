<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class PurgeJournalTest extends TestCase
{
    use RefreshDatabase;

    private function ligne(int $jours, string $evenement = 'LOGOUT'): ActivityLog
    {
        return ActivityLog::forceCreate(['evenement' => $evenement, 'gravite' => 'INFO', 'created_at' => now()->subDays($jours)->subMinute()]);
    }

    public function test_supprime_les_lignes_anciennes_et_garde_les_recentes(): void
    {
        $vieille = $this->ligne(91);
        $limite = $this->ligne(89);
        $recente = $this->ligne(1);

        $this->artisan('activity:purge', ['--days' => 90])->expectsOutputToContain('1 ligne(s)')->assertSuccessful();

        $this->assertNull(ActivityLog::find($vieille->id));
        $this->assertNotNull(ActivityLog::find($limite->id));
        $this->assertNotNull(ActivityLog::find($recente->id));
    }

    public function test_duree_par_defaut_depuis_la_configuration(): void
    {
        $this->ligne(100);
        $this->ligne(40);

        $this->artisan('activity:purge')->assertSuccessful();
        $this->assertSame(1, ActivityLog::count());

        config(['fmexpress.activite.retention_jours' => 30]);
        $this->artisan('activity:purge')->assertSuccessful();
        $this->assertSame(0, ActivityLog::count());
    }

    public function test_suppression_par_lots(): void
    {
        config(['fmexpress.activite.purge_lot' => 3]);
        foreach (range(1, 10) as $i) {
            $this->ligne(120);
        }
        $garde = $this->ligne(2);

        $this->artisan('activity:purge', ['--days' => 90])->expectsOutputToContain('10 ligne(s)')->assertSuccessful();

        $this->assertSame([$garde->id], ActivityLog::pluck('id')->all());
    }

    public function test_rien_a_purger(): void
    {
        $this->ligne(5);

        $this->artisan('activity:purge')->expectsOutputToContain('0 ligne(s)')->assertSuccessful();
        $this->assertSame(1, ActivityLog::count());
    }

    public function test_duree_invalide_refusee_sans_rien_supprimer(): void
    {
        $this->ligne(500);

        foreach (['0', '-5', 'abc', '1.5'] as $jours) {
            $this->artisan('activity:purge', ['--days' => $jours])->assertFailed();
        }

        $this->assertSame(1, ActivityLog::count());
    }

    public function test_planifiee_chaque_jour(): void
    {
        Artisan::call('schedule:list');
        $sortie = Artisan::output();

        $this->assertStringContainsString('activity:purge', $sortie);
        $this->assertMatchesRegularExpression('/15 3 \* \* \*\s+php artisan activity:purge/', $sortie);
    }
}
