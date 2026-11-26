<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexEnvoiRequest;
use App\Http\Requests\Api\V1\SimulationEnvoiRequest;
use App\Http\Requests\Api\V1\StoreEnvoiRequest;
use App\Http\Resources\Api\V1\EnvoiResource;
use App\Models\Envoi;
use App\Services\EnvoiService;
use App\Services\PricingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EnvoiController extends Controller
{
    public function index(IndexEnvoiRequest $request): JsonResponse
    {
        $user = $request->user();
        $perPage = (int) config('fmexpress.pagination', 10);

        $query = $user->envois()->with('lignes');

        if ($search = $request->validated('search')) {
            // Les caractères % _ saisis par l'utilisateur sont traités littéralement.
            $motif = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%';

            $query->where(function ($q) use ($motif) {
                foreach (['numero_suivi', 'expediteur_ville', 'destinataire_ville', 'destinataire_nom'] as $colonne) {
                    $q->orWhereRaw("LOWER({$colonne}) LIKE ? ESCAPE '!'", [$motif]);
                }
            });
        }

        if ($statut = $request->validated('statut')) {
            $query->where('statut', $statut);
        }

        if ($mode = $request->validated('mode_livraison')) {
            $query->where('mode_livraison', $mode);
        }

        if ($debut = $request->validated('date_debut')) {
            $query->whereDate('created_at', '>=', $debut);
        }

        if ($fin = $request->validated('date_fin')) {
            $query->whereDate('created_at', '<=', $fin);
        }

        $envois = $query->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage);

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

    /**
     * Devis sans création : le prix est calculé côté serveur.
     */
    public function simulation(SimulationEnvoiRequest $request, PricingService $pricing): JsonResponse
    {
        $donnees = $request->validated();

        $tarif = $pricing->calculerEnvoi(
            $donnees['articles'],
            $donnees['mode_livraison'],
            (bool) ($donnees['assurance'] ?? false),
            isset($donnees['valeur_declaree']) ? (float) $donnees['valeur_declaree'] : null,
        );

        return ApiResponse::success([
            ...$tarif,
            'delai' => config('fmexpress.modes_livraison.'.$donnees['mode_livraison'].'.delai'),
        ], 'Simulation du tarif.');
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $this->authorize('viewAny', Envoi::class);

        // Cherche uniquement parmi les envois du client : l'envoi d'un autre client
        // donne un 404 (on ne révèle pas son existence).
        $envoi = $request->user()->envois()->with('lignes')->findOrFail($id);

        return ApiResponse::success(new EnvoiResource($envoi), 'Détail de l\'envoi.');
    }
}
