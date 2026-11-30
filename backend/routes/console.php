<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Purge quotidienne du journal d'activité (conservation : fmexpress.activite.retention_jours, 90 par défaut).
// Nécessite la tâche cron « schedule:run » (voir docs/DEPLOIEMENT.md).
Schedule::command('activity:purge')->dailyAt('03:15')->withoutOverlapping();
