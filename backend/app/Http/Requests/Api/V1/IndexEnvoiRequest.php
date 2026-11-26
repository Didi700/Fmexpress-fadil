<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexEnvoiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', \App\Models\Envoi::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'statut' => ['nullable', 'string', Rule::in(array_keys(config('fmexpress.statuts')))],
            'mode_livraison' => ['nullable', 'string', Rule::in(array_keys(config('fmexpress.modes_livraison')))],
            'date_debut' => ['nullable', 'date_format:Y-m-d'],
            'date_fin' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_debut'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
