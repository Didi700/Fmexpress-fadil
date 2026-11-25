<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEnvoiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', \App\Models\Envoi::class) ?? false;
    }

    public function rules(): array
    {
        $categories = array_keys(config('fmexpress.categories'));
        $modes = array_keys(config('fmexpress.modes_livraison'));

        return [
            'expediteur_ville' => ['required', 'string', 'max:255'],
            'expediteur_adresse' => ['required', 'string', 'max:500'],
            'expediteur_code_postal' => ['required', 'string', 'max:10'],
            'destinataire_nom' => ['required', 'string', 'max:255'],
            'destinataire_telephone' => ['required', 'string', 'max:20'],
            'destinataire_adresse' => ['required', 'string', 'max:500'],
            'destinataire_ville' => ['required', 'string', 'max:255'],
            'description_contenu' => ['nullable', 'string', 'max:1000'],
            'valeur_declaree' => [Rule::requiredIf(fn () => $this->boolean('assurance')), 'nullable', 'numeric', 'min:0', Rule::when($this->boolean('assurance'), ['gt:0'])],
            'mode_livraison' => ['required', 'string', Rule::in($modes)],
            'assurance' => ['sometimes', 'boolean'],
            'articles' => ['required', 'array', 'min:1'],
            'articles.*.categorie' => ['required', 'string', Rule::in($categories)],
            'articles.*.quantite' => ['required', 'integer', 'min:1', 'max:1000'],
            'articles.*.poids' => ['required', 'numeric', 'min:0.01', 'max:1000'],
            'articles.*.description' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'articles.required' => 'Veuillez ajouter au moins un article.',
            'articles.min' => 'Veuillez ajouter au moins un article.',
            'articles.*.categorie.in' => 'Catégorie d\'article inconnue.',
            'mode_livraison.in' => 'Le mode de livraison doit être EXPRESS ou URGENTE.',
            'valeur_declaree.required' => "La valeur déclarée est obligatoire pour souscrire l'assurance.",
            'valeur_declaree.gt' => "La valeur déclarée doit être supérieure à 0 pour souscrire l'assurance.",
            'assurance.boolean' => 'Le champ assurance est invalide.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('assurance')) {
            $this->merge([
                'assurance' => filter_var($this->assurance, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false,
            ]);
        }
    }
}
