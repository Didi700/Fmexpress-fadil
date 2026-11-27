<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Journal d'activité de sécurité. Aucune donnée sensible : ni mot de passe, ni token,
 * ni corps de requête, ni en-têtes d'authentification, ni query string.
 * Purge automatique à 90 jours (sous-étape 2.8).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('email_saisi', 255)->nullable();   // uniquement si la saisie est une adresse e-mail valide
            $table->string('evenement', 50);
            $table->string('gravite', 10)->default('INFO');    // INFO, WARNING, ALERT
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('methode', 10)->nullable();
            $table->string('chemin', 255)->nullable();         // sans query string
            $table->unsignedSmallInteger('statut_http')->nullable();
            $table->string('device_name', 100)->nullable();
            $table->string('pays', 2)->nullable();             // rempli par la géolocalisation (2.7)
            $table->string('ville', 100)->nullable();          // approximative
            $table->string('geo_statut', 20)->nullable();
            $table->json('meta')->nullable();                  // liste blanche de clés (voir ActivityLog::META_AUTORISEES)
            $table->timestamp('created_at')->useCurrent();

            $table->index('created_at');
            $table->index(['user_id', 'created_at']);
            $table->index('ip');
            $table->index(['evenement', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
