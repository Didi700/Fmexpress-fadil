<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nombre de requêtes réellement regroupées dans une ligne du journal.
 * Le middleware dédoublonne les refus (401/403/429) à 1 ligne par minute : sans ce compteur,
 * la règle d'alerte « 10 refus 403 en 10 minutes » ne verrait qu'une ligne pour une rafale de 50 refus.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->unsignedInteger('occurrences')->default(1)->after('statut_http');
        });
    }

    public function down(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropColumn('occurrences');
        });
    }
};
