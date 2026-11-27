<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\RegisterRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function __construct(private ActivityLogger $journal) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        // Un compte inscrit via l'API est TOUJOURS CLIENT (le rôle n'est jamais lu de la requête).
        $user = User::create([
            'prenom' => $request->validated('prenom'),
            'nom' => $request->validated('nom'),
            'email' => $request->validated('email'),
            'password' => $request->validated('password'), // hashé par le cast du modèle
            'telephone' => $request->validated('telephone'),
            'role' => 'CLIENT',
        ]);

        $this->journal->enregistrer(ActivityLog::REGISTER, user: $user, deviceName: $request->validated('device_name'));

        return ApiResponse::created(
            $this->payloadToken($user, $request->validated('device_name')),
            'Compte créé avec succès.'
        );
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->validated('email'))->first();

        // Hash::check même si l'utilisateur n'existe pas : temps de réponse identique
        // (évite de deviner quels emails ont un compte).
        $hash = $user?->password ?? $this->hashFactice();
        $ok = Hash::check($request->validated('password'), $hash);

        if (! $user || ! $ok) {
            // Le mot de passe saisi n'est jamais journalisé ; l'e-mail seulement s'il est valide.
            $this->journal->enregistrer(
                ActivityLog::LOGIN_FAILED, ActivityLog::WARNING, $user,
                emailSaisi: $request->validated('email'), statutHttp: 401, deviceName: $request->validated('device_name'),
            );

            return ApiResponse::error('Ces identifiants ne correspondent pas à nos enregistrements.', 401);
        }

        $this->journal->enregistrer(ActivityLog::LOGIN_SUCCESS, user: $user, deviceName: $request->validated('device_name'));

        return ApiResponse::success(
            $this->payloadToken($user, $request->validated('device_name')),
            'Connexion réussie.'
        );
    }

    public function logout(Request $request): JsonResponse
    {
        $this->journal->enregistrer(ActivityLog::LOGOUT, user: $request->user(), deviceName: $request->user()->currentAccessToken()?->name);

        $request->user()->currentAccessToken()?->delete();

        return ApiResponse::success(null, 'Déconnexion réussie.');
    }

    public function me(Request $request): JsonResponse
    {
        return ApiResponse::success(new UserResource($request->user()), 'Profil récupéré.');
    }

    private function hashFactice(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(bin2hex(random_bytes(8)));
    }

    /**
     * Un seul token par appareil : se reconnecter depuis le même appareil
     * (même device_name) remplace l'ancien token.
     *
     * @return array<string, mixed>
     */
    private function payloadToken(User $user, ?string $deviceName): array
    {
        $nom = $deviceName ?: 'mobile';

        $user->tokens()->where('name', $nom)->delete();

        $minutes = config('sanctum.expiration');
        $expiresAt = $minutes ? now()->addMinutes((int) $minutes) : null;

        $token = $user->createToken($nom, ['*'], $expiresAt);

        return [
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt?->toIso8601String(),
            'user' => new UserResource($user),
        ];
    }
}
