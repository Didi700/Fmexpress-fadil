<?php

namespace App\Services;

use App\Models\Envoi;
use Illuminate\Support\Carbon;

class TrackingService
{
    /**
     * @return list<array{statut: string, label: string, atteint: bool, actuel: bool}>
     */
    public function timeline(Envoi $envoi): array
    {
        $etapes = [
            'EN_ATTENTE_CONFIRMATION',
            'CONFIRMEE',
            'RECUPERE',
            'EN_PREPARATION',
            'EN_TRANSIT',
            'ARRIVE_BENIN',
            'EN_LIVRAISON',
            'LIVRE',
        ];

        $labels = config('fmexpress.statuts');
        $annule = $envoi->statut === 'ANNULEE';
        $indexActuel = array_search($envoi->statut, $etapes, true);

        $timeline = [];

        foreach ($etapes as $index => $statut) {
            $atteint = ! $annule && $indexActuel !== false && $index <= $indexActuel;
            $timeline[] = [
                'statut' => $statut,
                'label' => $labels[$statut] ?? $statut,
                'atteint' => $atteint,
                'actuel' => ! $annule && $statut === $envoi->statut,
            ];
        }

        if ($annule) {
            $timeline[] = [
                'statut' => 'ANNULEE',
                'label' => $labels['ANNULEE'] ?? 'Annulée',
                'atteint' => true,
                'actuel' => true,
            ];
        }

        return $timeline;
    }

    public function trouverParNumero(string $numero): ?Envoi
    {
        return Envoi::query()
            ->with('lignes')
            ->where('numero_suivi', strtoupper(trim($numero)))
            ->first();
    }

    /**
     * Données publiques : pas d'email client, pas d'admins, pas de téléphone
     * ni d'adresse complète du destinataire.
     *
     * @return array<string, mixed>
     */
    public function payloadPublic(Envoi $envoi): array
    {
        return [
            'numero_suivi' => $envoi->numero_suivi,
            'statut' => $envoi->statut,
            'statut_label' => $envoi->status_label,
            'mode_livraison' => $envoi->mode_livraison,
            'poids_kg' => (float) $envoi->poids_kg,
            'created_at' => $envoi->created_at?->toIso8601String(),
            'updated_at' => $envoi->updated_at?->toIso8601String(),
            'expediteur' => [
                'ville' => $envoi->expediteur_ville,
                'code_postal' => $envoi->expediteur_code_postal,
            ],
            'destinataire' => [
                'nom' => $envoi->destinataire_nom,
                'ville' => $envoi->destinataire_ville,
            ],
            'articles' => $envoi->lignes->map(fn ($ligne) => [
                'categorie' => $ligne->categorie_produit,
                'categorie_label' => $ligne->getCategorieLabel(),
                'quantite' => $ligne->quantite,
                'poids_total' => (float) $ligne->poids_total,
            ])->values()->all(),
            'timeline' => $this->timeline($envoi),
        ];
    }
}
