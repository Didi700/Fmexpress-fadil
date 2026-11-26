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

    /**
     * Validation souple à la lecture : FM + 8 à 12 chiffres (anciens numéros acceptés).
     * Les nouveaux numéros, eux, font toujours 12 caractères (FM + AAAAMM + 4 chiffres).
     */
    public function formatValide(string $numero): bool
    {
        return (bool) preg_match('/^FM\d{8,12}$/', $this->normaliser($numero));
    }

    public function trouverParNumero(string $numero): ?Envoi
    {
        $numero = $this->normaliser($numero);

        if (! $this->formatValide($numero)) {
            return null;
        }

        return Envoi::query()->with('lignes')->where('numero_suivi', $numero)->first();
    }

    private function normaliser(string $numero): string
    {
        return strtoupper(trim($numero));
    }

    /**
     * « Koffi Mensah » → « Koffi M. » ; un nom d'un seul mot est gardé tel quel.
     */
    public function nomAbrege(string $nomComplet): string
    {
        $mots = preg_split('/\s+/u', trim($nomComplet), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($mots) < 2) {
            return $mots[0] ?? '';
        }

        return $mots[0].' '.mb_strtoupper(mb_substr(end($mots), 0, 1)).'.';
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
            ],
            'destinataire' => [
                'nom' => $this->nomAbrege($envoi->destinataire_nom),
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
