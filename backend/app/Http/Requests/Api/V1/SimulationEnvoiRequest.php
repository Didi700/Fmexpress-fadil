<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Validation\Rule;

/**
 * Devis : mêmes règles que la création pour la partie tarifaire, sans les adresses.
 */
class SimulationEnvoiRequest extends StoreEnvoiRequest
{
    public function rules(): array
    {
        return array_intersect_key(parent::rules(), array_flip([
            'valeur_declaree', 'mode_livraison', 'assurance', 'articles',
            'articles.*.categorie', 'articles.*.quantite', 'articles.*.poids', 'articles.*.description',
        ]));
    }
}
