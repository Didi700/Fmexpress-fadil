<?php

namespace App\Services;

use App\Models\Envoi;
use App\Models\LigneEnvoi;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class EnvoiService
{
    public function __construct(private PricingService $pricing) {}

    /**
     * @param  array<string, mixed>  $donnees
     */
    public function creer(User $user, array $donnees): Envoi
    {
        $tarification = $this->pricing->calculerEnvoi(
            $donnees['articles'],
            $donnees['mode_livraison'],
            (bool) ($donnees['assurance'] ?? false),
            isset($donnees['valeur_declaree']) ? (float) $donnees['valeur_declaree'] : null,
        );

        // Deux créations simultanées peuvent obtenir le même numéro : l'index unique
        // refuse la seconde, qui est alors rejouée avec un nouveau numéro.
        for ($essai = 1; ; $essai++) {
            try {
                return $this->enregistrer($user, $donnees, $tarification);
            } catch (UniqueConstraintViolationException $e) {
                if ($essai >= 3) {
                    throw $e;
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @param  array<string, mixed>  $tarification
     */
    private function enregistrer(User $user, array $donnees, array $tarification): Envoi
    {
        return DB::transaction(function () use ($user, $donnees, $tarification) {
            $envoi = Envoi::create([
                'user_id' => $user->id,
                'numero_suivi' => Envoi::generateNumeroSuivi(),
                'expediteur_ville' => $donnees['expediteur_ville'],
                'expediteur_adresse' => $donnees['expediteur_adresse'],
                'expediteur_code_postal' => $donnees['expediteur_code_postal'],
                'destinataire_nom' => $donnees['destinataire_nom'],
                'destinataire_telephone' => $donnees['destinataire_telephone'],
                'destinataire_adresse' => $donnees['destinataire_adresse'],
                'destinataire_ville' => $donnees['destinataire_ville'],
                'type_colis' => 'MULTIPLE',
                'poids_kg' => $tarification['poids_kg'],
                'description_contenu' => $donnees['description_contenu'] ?? null,
                'valeur_declaree' => $donnees['valeur_declaree'] ?? null,
                'mode_livraison' => $donnees['mode_livraison'],
                'assurance' => (bool) ($donnees['assurance'] ?? false),
                'prix_base' => $tarification['prix_base'],
                'prix_assurance' => $tarification['prix_assurance'],
                'prix_total' => $tarification['prix_total'],
                'statut' => 'EN_ATTENTE_CONFIRMATION',
                'statut_paiement' => 'EN_ATTENTE',
            ]);

            foreach ($tarification['lignes'] as $ligne) {
                LigneEnvoi::create([
                    'envoi_id' => $envoi->id,
                    ...$ligne,
                ]);
            }

            return $envoi->load('lignes');
        });
    }
}
