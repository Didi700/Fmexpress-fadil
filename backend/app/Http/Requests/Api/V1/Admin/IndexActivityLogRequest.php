<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Models\ActivityLog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexActivityLogRequest extends FormRequest
{
    /** Colonnes autorisées pour le tri (liste blanche). */
    public const TRIS = ['created_at', 'evenement', 'gravite', 'pays', 'ip', 'statut_http'];

    public function authorize(): bool
    {
        return true; // réservé SUPER_ADMIN par le middleware de rôle
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->pays)) {
            $this->merge(['pays' => strtoupper(trim($this->pays))]);
        }
    }

    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'integer', 'min:1'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'evenement' => ['nullable', 'string', Rule::in(ActivityLog::EVENEMENTS)],
            'ip' => ['nullable', 'ip'],
            'pays' => ['nullable', 'string', 'size:2', 'alpha:ascii'],
            'gravite' => ['nullable', 'string', Rule::in([ActivityLog::INFO, ActivityLog::WARNING, ActivityLog::ALERT])],
            'plateforme' => ['nullable', 'string', Rule::in(ActivityLog::PLATEFORMES)],
            'date_debut' => ['nullable', 'date_format:Y-m-d'],
            'date_fin' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_debut'],
            'tri' => ['nullable', 'string', Rule::in(self::TRIS)],
            'ordre' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
