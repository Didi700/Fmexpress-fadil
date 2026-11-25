<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les logs sont unifiés sur envoi_logs : on supprime l'ancienne table.
 * Les données de logs_actions_admin ne sont PAS reprises (décision : table à supprimer).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('logs_actions_admin');
    }

    public function down(): void
    {
        Schema::create('logs_actions_admin', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('envoi_id')->nullable()->constrained('envois')->onDelete('cascade');
            $table->text('action_effectuee');
            $table->timestamps();
        });
    }
};
