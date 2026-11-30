<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use Illuminate\Console\Command;

class ActivityPurge extends Command
{
    protected $signature = 'activity:purge {--days= : Conserve les N derniers jours (défaut : fmexpress.activite.retention_jours, 90)}';

    protected $description = 'Supprime, par lots, les lignes du journal d\'activité plus anciennes que N jours';

    public function handle(): int
    {
        $jours = $this->option('days') ?? config('fmexpress.activite.retention_jours', 90);

        if (! ctype_digit((string) $jours) || (int) $jours < 1) {
            $this->error('--days doit être un entier supérieur ou égal à 1.');

            return self::FAILURE;
        }

        $limite = now()->subDays((int) $jours);
        $lot = max(1, (int) config('fmexpress.activite.purge_lot', 1000));
        $total = 0;

        // Par lots d'identifiants : pas de gros DELETE qui verrouille la table (et DELETE ... LIMIT n'existe pas sur PostgreSQL).
        do {
            $ids = ActivityLog::query()->where('created_at', '<', $limite)->orderBy('id')->limit($lot)->pluck('id');
            $supprimes = $ids->isEmpty() ? 0 : ActivityLog::query()->whereIn('id', $ids)->delete();
            $total += $supprimes;
        } while ($supprimes > 0);

        $this->info("Journal purgé : {$total} ligne(s) de plus de {$jours} jours supprimée(s).");

        return self::SUCCESS;
    }
}
