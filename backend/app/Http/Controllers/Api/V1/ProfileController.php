<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdatePasswordRequest;
use App\Http\Requests\Api\V1\UpdateProfilRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\ActivityLog;
use App\Services\ActivityLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;

class ProfileController extends Controller
{
    public function update(UpdateProfilRequest $request): JsonResponse
    {
        $request->user()->update($request->validated());

        return ApiResponse::success(
            new UserResource($request->user()->fresh()),
            'Vos informations ont été mises à jour avec succès.'
        );
    }

    public function updatePassword(UpdatePasswordRequest $request, ActivityLogger $journal): JsonResponse
    {
        $user = $request->user();

        if (! Hash::check($request->current_password, $user->password)) {
            return ApiResponse::error('Le mot de passe actuel est incorrect.', 422, [
                'current_password' => ['Le mot de passe actuel est incorrect.'],
            ]);
        }

        $user->update(['password' => $request->password]);

        // Révoque les tokens des autres appareils ; l'appareil courant reste connecté.
        $user->tokens()->where('id', '!=', $user->currentAccessToken()?->id)->delete();

        $journal->enregistrer(ActivityLog::PASSWORD_CHANGED, user: $user);

        return ApiResponse::success(null, 'Votre mot de passe a été changé avec succès.');
    }
}
