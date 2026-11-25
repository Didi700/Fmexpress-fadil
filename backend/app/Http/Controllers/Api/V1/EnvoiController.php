<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreEnvoiRequest;
use App\Http\Resources\Api\V1\EnvoiResource;
use App\Models\Envoi;
use App\Services\EnvoiService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EnvoiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Envoi::class);

        $user = $request->user();
        $perPage = (int) config('fmexpress.pagination', 10);

        $query = $user->envois()->with('lignes');

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('numero_suivi', 'like', '%'.$search.'%')
                    ->orWhere('expediteur_ville', 'like', '%'.$search.'%')
                    ->orWhere('destinataire_ville', 'like', '%'.$search.'%')
                    ->orWhere('destinataire_nom', 'like', '%'.$search.'%');
            });
        }

        if ($statut = $request->input('statut')) {
            $query->where('statut', $statut);
        }

        if ($mode = $request->input('mode_livraison')) {
            $query->where('mode_livraison', $mode);
        }

        if ($request->filled('date_debut')) {
            $query->whereDate('created_at', '>=', $request->input('date_debut'));
        }

        if ($request->filled('date_fin')) {
            $query->whereDate('created_at', '<=', $request->input('date_fin'));
        }

        $envois = $query->orderByDesc('created_at')->paginate($perPage);

        return ApiResponse::success([
            'items' => EnvoiResource::collection($envois->items()),
            'meta' => [
                'current_page' => $envois->currentPage(),
                'last_page' => $envois->lastPage(),
                'per_page' => $envois->perPage(),
                'total' => $envois->total(),
            ],
            'stats' => [
                'total' => $user->envois()->count(),
                'en_cours' => $user->envois()->whereNotIn('statut', ['LIVRE', 'ANNULEE'])->count(),
                'livres' => $user->envois()->where('statut', 'LIVRE')->count(),
                'annules' => $user->envois()->where('statut', 'ANNULEE')->count(),
            ],
        ], 'Liste des envois.');
    }

    public function store(StoreEnvoiRequest $request, EnvoiService $envoiService): JsonResponse
    {
        $envoi = $envoiService->creer($request->user(), $request->validated());

        return ApiResponse::created(
            (new EnvoiResource($envoi))->resolve(),
            'Votre envoi a été créé avec succès. Numéro de suivi : '.$envoi->numero_suivi
        );
    }

    public function show(Request $request, Envoi $envoi): JsonResponse
    {
        $this->authorize('view', $envoi);

        $envoi->load('lignes');

        return ApiResponse::success(new EnvoiResource($envoi), 'Détail de l\'envoi.');
    }
}
