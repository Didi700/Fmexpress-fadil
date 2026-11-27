<?php

namespace App\Services;

use App\Models\Envoi;
use Carbon\CarbonInterface;

class StatistiquesService
{
    /**
     * Deux chiffres d'affaires (décisions validées) :
     *  - encaissé  : envois dont le paiement est PAYE (REMBOURSE et EN_ATTENTE exclus) ;
     *  - potentiel : tous les envois hors ANNULEE.
     *
     * @return array{encaisse: float, potentiel: float}
     */
    public function chiffreAffaires(?CarbonInterface $debut = null, ?CarbonInterface $fin = null, ?int $userId = null): array
    {
        $base = fn () => Envoi::query()
            ->when($debut, fn ($q) => $q->where('created_at', '>=', $debut))
            ->when($fin, fn ($q) => $q->where('created_at', '<=', $fin))
            ->when($userId, fn ($q) => $q->where('user_id', $userId));

        return [
            'encaisse' => round((float) $base()->where('statut_paiement', 'PAYE')->sum('prix_total'), 2),
            'potentiel' => round((float) $base()->where('statut', '!=', 'ANNULEE')->sum('prix_total'), 2),
        ];
    }
}
