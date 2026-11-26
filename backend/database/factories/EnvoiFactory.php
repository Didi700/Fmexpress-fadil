<?php

namespace Database\Factories;

use App\Models\Envoi;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Envoi>
 */
class EnvoiFactory extends Factory
{
    protected $model = Envoi::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'numero_suivi' => 'FM'.date('Ym').str_pad((string) fake()->unique()->numberBetween(1, 9999), 4, '0', STR_PAD_LEFT),
            'expediteur_ville' => 'Paris',
            'expediteur_adresse' => '1 rue de Rivoli',
            'expediteur_code_postal' => '75001',
            'destinataire_nom' => fake()->firstName().' '.fake()->lastName(),
            'destinataire_telephone' => '+22997000000',
            'destinataire_adresse' => 'Quartier Haie Vive',
            'destinataire_ville' => 'Cotonou',
            'type_colis' => 'MULTIPLE',
            'poids_kg' => 2,
            'mode_livraison' => 'EXPRESS',
            'assurance' => false,
            'prix_base' => 30,
            'prix_assurance' => 0,
            'prix_total' => 30,
            'statut' => 'EN_ATTENTE_CONFIRMATION',
            'statut_paiement' => 'EN_ATTENTE',
        ];
    }
}
