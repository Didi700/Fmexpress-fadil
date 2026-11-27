<?php

namespace App\Http\Requests\Api\V1\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexEnvoiRequest extends FormRequest
{
    public const TRIS = ['created_at', 'prix_total', 'statut', 'numero_suivi'];

    public function authorize(): bool
    {
        return true; // accès contrôlé par le middleware de rôle
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'statut' => ['nullable', 'string', Rule::in(array_keys(config('fmexpress.statuts')))],
            'statut_paiement' => ['nullable', 'string', Rule::in(array_keys(config('fmexpress.statuts_paiement')))],
            'mode_livraison' => ['nullable', 'string', Rule::in(array_keys(config('fmexpress.modes_livraison')))],
            'user_id' => ['nullable', 'integer', 'min:1'],
            'date_debut' => ['nullable', 'date_format:Y-m-d'],
            'date_fin' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_debut'],
            'tri' => ['nullable', 'string', Rule::in(self::TRIS)],
            'ordre' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return ['per_page.max' => 'Le nombre d\'éléments par page ne peut pas dépasser 50.'];
    }
}
