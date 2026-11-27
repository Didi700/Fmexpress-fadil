<?php

namespace App\Http\Resources\Api\V1\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Liste blanche de champs : jamais password / remember_token. */
class AdminClientResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'prenom' => $this->prenom,
            'nom' => $this->nom,
            'email' => $this->email,
            'telephone' => $this->telephone,
            'adresse' => $this->adresse,
            'ville' => $this->ville,
            'code_postal' => $this->code_postal,
            'envois_count' => $this->whenHas('envois_count'),
            'total_depense' => $this->whenHas('total_depense', fn ($v) => round((float) $v, 2)),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
