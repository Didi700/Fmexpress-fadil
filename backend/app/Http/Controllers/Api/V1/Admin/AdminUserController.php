<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\OperationImpossibleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\IndexAdminUserRequest;
use App\Http\Requests\Api\V1\Admin\StoreAdminUserRequest;
use App\Http\Resources\Api\V1\Admin\AdminUserResource;
use App\Models\User;
use App\Services\AdminUserService;
use App\Support\ApiResponse;
use App\Support\Recherche;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Gestion des administrateurs : SUPER_ADMIN uniquement (middleware de rôle). */
class AdminUserController extends Controller
{
    public function index(IndexAdminUserRequest $request): JsonResponse
    {
        $v = $request->validated();

        $query = User::query()->whereIn('role', AdminUserService::ROLES_ADMIN);

        match ($v['etat'] ?? 'actifs') {
            'tous' => $query->withTrashed(),
            'supprimes' => $query->onlyTrashed(),
            default => null,
        };

        if (! empty($v['role'])) {
            $query->where('role', $v['role']);
        }

        if (! empty($v['search'])) {
            Recherche::appliquer($query, ['prenom', 'nom', 'email'], $v['search']);
        }

        $admins = $query->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($v['per_page'] ?? (int) config('fmexpress.pagination', 10));

        return ApiResponse::success([
            'items' => AdminUserResource::collection($admins->items()),
            'meta' => [
                'current_page' => $admins->currentPage(),
                'last_page' => $admins->lastPage(),
                'per_page' => $admins->perPage(),
                'total' => $admins->total(),
            ],
        ], 'Liste des administrateurs.');
    }

    public function store(StoreAdminUserRequest $request, AdminUserService $service): JsonResponse
    {
        $admin = $service->creer($request->validated(), $request->user());

        return ApiResponse::created(new AdminUserResource($admin), 'Administrateur créé avec succès.');
    }

    public function destroy(Request $request, int $id, AdminUserService $service): JsonResponse
    {
        try {
            $supprime = $service->supprimer($request->user(), $id);
        } catch (OperationImpossibleException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }

        return ApiResponse::success(new AdminUserResource($supprime), 'Administrateur supprimé avec succès.');
    }
}
