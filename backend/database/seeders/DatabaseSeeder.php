<?php

namespace Database\Seeders;

use App\Models\Envoi;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Données de test : UNIQUEMENT en APP_ENV=local (mots de passe faibles).
 * En production, créer le premier SUPER_ADMIN avec : php artisan admin:create
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            $this->command?->warn('Seeder ignoré : réservé à APP_ENV=local. Utilisez « php artisan admin:create ».');

            return;
        }

        // Le mot de passe est hashé par le cast `hashed` du modèle : on le passe en clair.
        User::create(['prenom' => 'Super', 'nom' => 'Admin', 'email' => 'superadmin@fmexpress.test', 'password' => 'password123', 'role' => 'SUPER_ADMIN']);
        User::create(['prenom' => 'John', 'nom' => 'Doe', 'email' => 'admin@fmexpress.test', 'password' => 'password123', 'role' => 'ADMIN']);

        $client = User::create([
            'prenom' => 'Marie', 'nom' => 'Dossa', 'email' => 'marie@fmexpress.test', 'password' => 'password123',
            'telephone' => '+229 97 65 45 67', 'role' => 'CLIENT',
        ]);

        foreach ([['EN_ATTENTE_CONFIRMATION', 'EN_ATTENTE', 120], ['EN_TRANSIT', 'PAYE', 50], ['LIVRE', 'PAYE', 200]] as [$statut, $paiement, $prix]) {
            Envoi::factory()->for($client)->create([
                'numero_suivi' => Envoi::generateNumeroSuivi(),
                'statut' => $statut, 'statut_paiement' => $paiement,
                'prix_base' => $prix, 'prix_total' => $prix,
            ]);
        }
    }
}
