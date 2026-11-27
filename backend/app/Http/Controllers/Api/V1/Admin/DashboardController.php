<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Admin\AdminEnvoiResource;
use App\Models\Envoi;
use App\Models\User;
use App\Services\StatistiquesService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function index(StatistiquesService $statistiques): JsonResponse
    {
        $totaux = $statistiques->chiffreAffaires();
        $mois = $statistiques->chiffreAffaires(now()->startOfMonth(), now()->endOfMonth());

        $derniers = Envoi::with('user')->withCount('lignes')
            ->orderByDesc('created_at')->orderByDesc('id')->take(10)->get();

        return ApiResponse::success([
            'stats' => [
                'total_envois' => Envoi::count(),
                'total_clients' => User::where('role', 'CLIENT')->count(),
                'en_attente' => Envoi::where('statut', 'EN_ATTENTE_CONFIRMATION')->count(),
                'en_transit' => Envoi::whereIn('statut', ['EN_TRANSIT', 'EN_PREPARATION', 'RECUPERE'])->count(),
                'livres' => Envoi::where('statut', 'LIVRE')->count(),
                'annules' => Envoi::where('statut', 'ANNULEE')->count(),
                'ca_encaisse_total' => $totaux['encaisse'],
                'ca_potentiel_total' => $totaux['potentiel'],
                'ca_encaisse_mois' => $mois['encaisse'],
                'ca_potentiel_mois' => $mois['potentiel'],
            ],
            'derniers_envois' => AdminEnvoiResource::collection($derniers),
        ], 'Tableau de bord administrateur.');
    }
}
