<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class MetaController extends Controller
{
    public function tarifs(): JsonResponse
    {
        return ApiResponse::success([
            'identite' => config('fmexpress.identite'),
            'assurance_taux' => config('fmexpress.assurance_taux'),
            'modes_livraison' => config('fmexpress.modes_livraison'),
            'categories' => config('fmexpress.categories'),
            'statuts' => config('fmexpress.statuts'),
            'statuts_paiement' => config('fmexpress.statuts_paiement'),
        ], 'Tarifs et référentiels.');
    }
}
