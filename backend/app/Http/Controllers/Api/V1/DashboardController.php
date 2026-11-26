<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\EnvoiResource;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $stats = [
            'total_envois' => $user->envois()->count(),
            'en_cours' => $user->envois()->whereNotIn('statut', ['LIVRE', 'ANNULEE'])->count(),
            'livres' => $user->envois()->where('statut', 'LIVRE')->count(),
            // Les envois annulés ne comptent pas dans les dépenses.
            'total_depense' => (float) $user->envois()->where('statut', '!=', 'ANNULEE')->sum('prix_total'),
        ];

        $envois = $user->envois()
            ->with('lignes')
            ->orderByDesc('created_at')
            ->take(10)
            ->get();

        return ApiResponse::success([
            'stats' => $stats,
            'derniers_envois' => EnvoiResource::collection($envois),
        ], 'Tableau de bord.');
    }
}
