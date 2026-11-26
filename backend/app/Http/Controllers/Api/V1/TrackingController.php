<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\TrackingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class TrackingController extends Controller
{
    public function show(string $numero, TrackingService $tracking): JsonResponse
    {
        // Format invalide et numéro inconnu donnent exactement la même réponse 404.
        $envoi = $tracking->trouverParNumero($numero);

        if (! $envoi) {
            return ApiResponse::error('Aucun envoi trouvé avec ce numéro de suivi.', 404);
        }

        return ApiResponse::success($tracking->payloadPublic($envoi), 'Suivi du colis.');
    }
}
