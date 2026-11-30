<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\IndexActivityLogRequest;
use App\Http\Resources\Api\V1\Admin\ActivityLogResource;
use App\Models\ActivityLog;
use App\Support\ApiResponse;
use App\Support\AttributionGeo;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;

/** Consultation du journal d'activité : SUPER_ADMIN uniquement (middleware de rôle). Lecture seule. */
class ActivityLogController extends Controller
{
    public function index(IndexActivityLogRequest $request): JsonResponse
    {
        $v = $request->validated();

        $query = ActivityLog::query()->with('user:id,prenom,nom,email,role,deleted_at');

        if (! empty($v['user_id'])) {
            $query->where('user_id', $v['user_id']);
        }
        if (! empty($v['email'])) {
            $query->where('email_saisi', mb_strtolower($v['email']));
        }
        if (! empty($v['evenement'])) {
            $query->where('evenement', $v['evenement']);
        }
        if (! empty($v['ip'])) {
            $query->where('ip', $v['ip']);
        }
        if (! empty($v['pays'])) {
            $query->where('pays', $v['pays']);
        }
        if (! empty($v['gravite'])) {
            $query->where('gravite', $v['gravite']);
        }
        if (! empty($v['plateforme'])) {
            $query->plateforme($v['plateforme']);
        }
        if (! empty($v['date_debut'])) {
            $query->where('created_at', '>=', Carbon::parse($v['date_debut'])->startOfDay());
        }
        if (! empty($v['date_fin'])) {
            $query->where('created_at', '<=', Carbon::parse($v['date_fin'])->endOfDay());
        }

        $sens = ($v['ordre'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $query->orderBy($v['tri'] ?? 'created_at', $sens)->orderBy('id', $sens);

        $page = $query->paginate($v['per_page'] ?? (int) config('fmexpress.pagination', 10));

        $avecGeo = collect($page->items())->contains(fn (ActivityLog $l) => $l->pays !== null || $l->ville !== null);

        return ApiResponse::success([
            'items' => ActivityLogResource::collection($page->items()),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
            'attribution' => $avecGeo ? AttributionGeo::donnees() : null,
        ], 'Journal d\'activité.');
    }
}
