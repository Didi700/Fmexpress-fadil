<?php

namespace App\Http\Resources\Api\V1\Admin;

use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Liste blanche de champs. La ville est toujours marquée approximative. */
class ActivityLogResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'evenement' => $this->evenement,
            'gravite' => $this->gravite,
            'utilisateur' => $this->user ? [
                'id' => $this->user->id,
                'nom' => trim($this->user->prenom.' '.$this->user->nom),
                'email' => $this->user->email,
                'role' => $this->user->role,
            ] : null,
            'email_saisi' => $this->email_saisi,
            'ip' => $this->ip,
            'pays' => $this->pays,
            'ville' => $this->ville,
            'ville_approximative' => true,
            'geo_statut' => $this->geo_statut,
            'plateforme' => ActivityLog::plateforme($this->user_agent, $this->device_name),
            'device_name' => $this->device_name,
            'user_agent' => $this->user_agent,
            'methode' => $this->methode,
            'chemin' => $this->chemin,
            'statut_http' => $this->statut_http,
            'occurrences' => (int) $this->occurrences,
            'meta' => $this->meta,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
