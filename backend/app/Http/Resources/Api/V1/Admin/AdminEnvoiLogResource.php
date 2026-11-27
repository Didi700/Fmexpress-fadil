<?php

namespace App\Http\Resources\Api\V1\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminEnvoiLogResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action,
            'ancienne_valeur' => $this->ancienne_valeur,
            'nouvelle_valeur' => $this->nouvelle_valeur,
            'admin' => $this->admin ? [
                'id' => $this->admin->id,
                'nom' => $this->admin->full_name,
                'supprime' => $this->admin->trashed(),
            ] : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
