<?php

namespace App\Http\Requests\Api\V1\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class StatistiquesRequest extends FormRequest
{
    public const MAX_MOIS = 24;

    public function authorize(): bool
    {
        return true; // accès contrôlé par le middleware de rôle
    }

    public function rules(): array
    {
        return [
            'mois_debut' => ['nullable', 'date_format:Y-m'],
            'mois_fin' => ['nullable', 'date_format:Y-m'],
        ];
    }

    public function messages(): array
    {
        return [
            'mois_debut.date_format' => 'Le mois de début doit être au format AAAA-MM (ex. 2026-03).',
            'mois_fin.date_format' => 'Le mois de fin doit être au format AAAA-MM (ex. 2026-11).',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            [$debut, $fin] = $this->periode();

            if ($fin->lt($debut)) {
                $v->errors()->add('mois_fin', 'Le mois de fin doit être postérieur ou égal au mois de début.');
            } elseif ($debut->diffInMonths($fin) + 1 > self::MAX_MOIS) {
                $v->errors()->add('mois_fin', 'La période ne peut pas dépasser '.self::MAX_MOIS.' mois.');
            }
        });
    }

    /**
     * Par défaut : les 12 derniers mois (mois courant inclus).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function periode(): array
    {
        $fin = $this->input('mois_fin')
            ? CarbonImmutable::createFromFormat('!Y-m', $this->input('mois_fin'))
            : CarbonImmutable::now()->startOfMonth();

        $debut = $this->input('mois_debut')
            ? CarbonImmutable::createFromFormat('!Y-m', $this->input('mois_debut'))
            : $fin->subMonths(11);

        return [$debut->startOfMonth(), $fin->startOfMonth()];
    }
}
