<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\StatistiquesRequest;
use App\Services\StatistiquesService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class StatistiquesController extends Controller
{
    public function index(StatistiquesRequest $request, StatistiquesService $statistiques): JsonResponse
    {
        [$debut, $fin] = $request->periode();

        return ApiResponse::success($statistiques->rapport($debut, $fin), 'Statistiques.');
    }
}
