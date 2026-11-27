<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\IndexClientRequest;
use App\Http\Resources\Api\V1\Admin\AdminClientResource;
use App\Http\Resources\Api\V1\Admin\AdminEnvoiResource;
use App\Models\Envoi;
use App\Models\User;
use App\Services\StatistiquesService;
use App\Support\ApiResponse;
use App\Support\Recherche;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientController extends Controller
{
    /**
     * « total_depense » = somme des envois hors ANNULEE.
     */
    public function index(IndexClientRequest $request): JsonResponse
    {
        $v = $request->validated();

        $query = User::query()
            ->select('users.*')
            ->selectSub(
                Envoi::query()
                    ->selectRaw('COALESCE(SUM(prix_total), 0)')
                    ->whereColumn('envois.user_id', 'users.id')
                    ->where('statut', '!=', 'ANNULEE'),
                'total_depense'
            )
            ->withCount('envois')
            ->where('role', 'CLIENT');

        if (! empty($v['search'])) {
            Recherche::appliquer($query, ['users.prenom', 'users.nom', 'users.email', 'users.telephone'], $v['search']);
        }

        $query->orderBy($v['tri'] ?? 'created_at', $v['ordre'] ?? 'desc')->orderByDesc('users.id');

        $clients = $query->paginate($v['per_page'] ?? (int) config('fmexpress.pagination', 10));

        return ApiResponse::success([
            'items' => AdminClientResource::collection($clients->items()),
            'meta' => [
                'current_page' => $clients->currentPage(),
                'last_page' => $clients->lastPage(),
                'per_page' => $clients->perPage(),
                'total' => $clients->total(),
            ],
        ], 'Liste des clients.');
    }

    /**
     * Panier moyen = total dépensé (hors ANNULEE) / nombre d'envois hors ANNULEE ; 0 sans envoi.
     */
    public function show(Request $request, int $id, StatistiquesService $statistiques): JsonResponse
    {
        $perPage = min(50, max(1, (int) $request->query('per_page', config('fmexpress.pagination', 10))));

        $client = User::where('role', 'CLIENT')->findOrFail($id);

        $ca = $statistiques->chiffreAffaires(userId: $client->id);
        $horsAnnules = $client->envois()->where('statut', '!=', 'ANNULEE')->count();
        $dernier = $client->envois()->orderByDesc('created_at')->orderByDesc('id')->first();

        $envois = $client->envois()->withCount('lignes')
            ->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage);

        return ApiResponse::success([
            'client' => new AdminClientResource($client),
            'stats' => [
                'total_envois' => $client->envois()->count(),
                'envois_hors_annules' => $horsAnnules,
                'ca_encaisse' => $ca['encaisse'],
                'ca_potentiel' => $ca['potentiel'],
                'panier_moyen' => $horsAnnules > 0 ? round($ca['potentiel'] / $horsAnnules, 2) : 0.0,
                'dernier_envoi' => $dernier?->created_at?->toIso8601String(),
            ],
            'envois' => [
                'items' => AdminEnvoiResource::collection($envois->items()),
                'meta' => [
                    'current_page' => $envois->currentPage(),
                    'last_page' => $envois->lastPage(),
                    'per_page' => $envois->perPage(),
                    'total' => $envois->total(),
                ],
            ],
        ], 'Détail du client.');
    }
}
