<?php

namespace App\Http\Resources\Api\V1;

use App\Services\TrackingService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EnvoiResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'numero_suivi' => $this->numero_suivi,
            'expediteur_ville' => $this->expediteur_ville,
            'expediteur_adresse' => $this->expediteur_adresse,
            'expediteur_code_postal' => $this->expediteur_code_postal,
            'destinataire_nom' => $this->destinataire_nom,
            'destinataire_telephone' => $this->destinataire_telephone,
            'destinataire_adresse' => $this->destinataire_adresse,
            'destinataire_ville' => $this->destinataire_ville,
            'type_colis' => $this->type_colis,
            'poids_kg' => (float) $this->poids_kg,
            'description_contenu' => $this->description_contenu,
            'valeur_declaree' => $this->valeur_declaree !== null ? (float) $this->valeur_declaree : null,
            'mode_livraison' => $this->mode_livraison,
            'assurance' => (bool) $this->assurance,
            'prix_base' => (float) $this->prix_base,
            'prix_assurance' => (float) $this->prix_assurance,
            'prix_total' => (float) $this->prix_total,
            'statut' => $this->statut,
            'statut_label' => $this->status_label,
            'statut_paiement' => $this->statut_paiement,
            'statut_paiement_label' => $this->paiement_label,
            'lignes' => LigneEnvoiResource::collection($this->whenLoaded('lignes')),
            'timeline' => $this->when(
                $request->routeIs('envois.show', 'dashboard'),
                fn () => app(TrackingService::class)->timeline($this->resource)
            ),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
