<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AlertesSecuriteService;
use App\Services\TokenAdminService;
use App\Support\ApiResponse;
use App\Support\AttributionGeo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Sécurité : alertes (SUPER_ADMIN) et révocation de tokens (ADMIN, avec garde-fou sur les super admins). */
class SecurityController extends Controller
{
    public function alertes(Request $request, AlertesSecuriteService $service): JsonResponse
    {
        $max = (int) config('fmexpress.activite.alertes.periode_max_heures', 720);

        $v = $request->validate(['heures' => ['nullable', 'integer', 'min:1', 'max:'.$max]]);
        $heures = (int) ($v['heures'] ?? config('fmexpress.activite.alertes.periode_defaut_heures', 24));

        $alertes = $service->alertes($heures);

        return ApiResponse::success([
            'items' => $alertes,
            'periode_heures' => $heures,
            'avertissement' => 'Une alerte est une information à vérifier, jamais une preuve : aucun blocage automatique. '
                .'Le pays déduit d\'une adresse IP est un indice (réseaux mobiles partagés, VPN).',
            'attribution' => collect($alertes)->contains(fn ($a) => $a['pays'] !== null) ? AttributionGeo::donnees() : null,
        ], 'Alertes de sécurité.');
    }

    public function tokens(Request $request, int $id, TokenAdminService $service): JsonResponse
    {
        $cible = $service->utilisateur($id);

        return ApiResponse::success([
            'utilisateur' => $this->resume($cible),
            'tokens' => $service->lister($request->user(), $cible),
        ], 'Tokens de l\'utilisateur.');
    }

    public function revoquer(Request $request, int $id, TokenAdminService $service): JsonResponse
    {
        $r = $service->revoquer($request->user(), $id);

        return ApiResponse::success(['token_id' => $r['token_id'], 'utilisateur' => $this->resume($r['utilisateur'])], 'Token révoqué.');
    }

    public function revoquerTous(Request $request, int $id, TokenAdminService $service): JsonResponse
    {
        $nombre = $service->revoquerTous($request->user(), $id);

        return ApiResponse::success(['utilisateur_id' => $id, 'tokens_revoques' => $nombre], 'Tokens révoqués.');
    }

    /** @return array<string, mixed> */
    private function resume(User $u): array
    {
        return ['id' => $u->id, 'nom' => trim($u->prenom.' '.$u->nom), 'email' => $u->email, 'role' => $u->role];
    }
}
