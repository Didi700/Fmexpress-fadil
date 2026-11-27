<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\ActionInterditeException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\IndexEnvoiRequest;
use App\Http\Requests\Api\V1\Admin\UpdatePaiementRequest;
use App\Http\Requests\Api\V1\Admin\UpdateStatutRequest;
use App\Http\Resources\Api\V1\Admin\AdminEnvoiResource;
use App\Models\Envoi;
use App\Services\EnvoiAdminService;
use App\Support\ApiResponse;
use App\Support\Recherche;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EnvoiController extends Controller
{
    public function index(IndexEnvoiRequest $request): JsonResponse
    {
        $v = $request->validated();

        $query = Envoi::query()->with('user')->withCount('lignes');

        if (! empty($v['search'])) {
            // Colonnes de l'envoi OU du client (nom, prénom, email).
            $motif = Recherche::motif($v['search']);

            $query->where(function ($q) use ($motif) {
                foreach (['numero_suivi', 'destinataire_nom', 'destinataire_ville', 'expediteur_ville'] as $colonne) {
                    $q->orWhereRaw("LOWER(envois.{$colonne}) LIKE ? ESCAPE '!'", [$motif]);
                }

                // where() imbriqué : les OR ne doivent pas casser la jointure envois.user_id = users.id.
                $q->orWhereHas('user', function ($u) use ($motif) {
                    $u->where(function ($w) use ($motif) {
                        foreach (['prenom', 'nom', 'email'] as $colonne) {
                            $w->orWhereRaw("LOWER(users.{$colonne}) LIKE ? ESCAPE '!'", [$motif]);
                        }
                    });
                });
            });
        }

        foreach (['statut', 'statut_paiement', 'mode_livraison', 'user_id'] as $filtre) {
            if (! empty($v[$filtre])) {
                $query->where($filtre, $v[$filtre]);
            }
        }

        if (! empty($v['date_debut'])) {
            $query->whereDate('created_at', '>=', $v['date_debut']);
        }

        if (! empty($v['date_fin'])) {
            $query->whereDate('created_at', '<=', $v['date_fin']);
        }

        // Tri sur liste blanche (validée), puis id pour un ordre stable entre les pages.
        $query->orderBy($v['tri'] ?? 'created_at', $v['ordre'] ?? 'desc')->orderByDesc('id');

        $envois = $query->paginate($v['per_page'] ?? (int) config('fmexpress.pagination', 10));

        return ApiResponse::success([
            'items' => AdminEnvoiResource::collection($envois->items()),
            'meta' => [
                'current_page' => $envois->currentPage(),
                'last_page' => $envois->lastPage(),
                'per_page' => $envois->perPage(),
                'total' => $envois->total(),
            ],
        ], 'Liste des envois.');
    }

    public function show(int $id): JsonResponse
    {
        $envoi = Envoi::with([
            'user', 'lignes',
            'logs' => fn ($q) => $q->with('admin')->orderByDesc('created_at')->orderByDesc('id'),
        ])->findOrFail($id);

        return ApiResponse::success(new AdminEnvoiResource($envoi), 'Détail de l\'envoi.');
    }

    public function updateStatut(UpdateStatutRequest $request, int $id, EnvoiAdminService $service): JsonResponse
    {
        try {
            $modifie = $service->changerStatut($id, $request->validated('statut'), $request->user());
        } catch (ActionInterditeException $e) {
            return ApiResponse::error($e->getMessage(), 403);
        }

        return $this->reponse($id, $modifie, 'Statut mis à jour avec succès.');
    }

    public function updatePaiement(UpdatePaiementRequest $request, int $id, EnvoiAdminService $service): JsonResponse
    {
        try {
            $modifie = $service->changerPaiement($id, $request->validated('statut_paiement'), $request->user());
        } catch (ActionInterditeException $e) {
            return ApiResponse::error($e->getMessage(), 403);
        }

        return $this->reponse($id, $modifie, 'Statut de paiement mis à jour avec succès.');
    }

    private function reponse(int $id, bool $modifie, string $messageSucces): JsonResponse
    {
        $envoi = Envoi::with([
            'user', 'lignes',
            'logs' => fn ($q) => $q->with('admin')->orderByDesc('created_at')->orderByDesc('id'),
        ])->findOrFail($id);

        return ApiResponse::success(
            new AdminEnvoiResource($envoi),
            $modifie ? $messageSucces : 'Aucun changement : la valeur est déjà celle demandée.'
        );
    }
}
