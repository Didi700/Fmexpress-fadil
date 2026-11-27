<?php

namespace App\Http\Requests\Api\V1\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePaiementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // accès contrôlé par le middleware de rôle
    }

    public function rules(): array
    {
        return ['statut_paiement' => ['required', 'string', Rule::in(array_keys(config('fmexpress.statuts_paiement')))]];
    }

    public function messages(): array
    {
        return [
            'statut_paiement.required' => 'Le statut de paiement est obligatoire.',
            'statut_paiement.in' => 'Statut de paiement inconnu.',
        ];
    }
}
