<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LigneEnvoiResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'categorie_produit' => $this->categorie_produit,
            'categorie_label' => $this->getCategorieLabel(),
            'quantite' => $this->quantite,
            'poids_unitaire' => (float) $this->poids_unitaire,
            'poids_total' => (float) $this->poids_total,
            'prix_unitaire' => (float) $this->prix_unitaire,
            'prix_total' => (float) $this->prix_total,
            'description' => $this->description,
        ];
    }
}
