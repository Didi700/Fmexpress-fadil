<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Collection;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Liste et révocation des tokens d'API. Un token n'est JAMAIS relu : seule son empreinte est
 * stockée en base, et seules des métadonnées (nom, dates) sont exposées.
 */
class TokenAdminService
{
    public function __construct(private ActivityLogger $journal) {}

    /** Un ADMIN n'agit que sur des CLIENTS ; seul un SUPER_ADMIN touche aux tokens des admins (et des super admins). */
    private function verifierDroit(User $acteur, User $cible): void
    {
        if ($acteur->role !== 'SUPER_ADMIN' && $cible->role !== 'CLIENT') {
            throw new AccessDeniedHttpException('Accès refusé.');
        }
    }

    public function utilisateur(int $id): User
    {
        return User::query()->findOrFail($id);   // les comptes supprimés n'ont plus de tokens → 404
    }

    /** @return Collection<int, array<string, mixed>> métadonnées uniquement */
    public function lister(User $acteur, User $cible): Collection
    {
        $this->verifierDroit($acteur, $cible);

        return $cible->tokens()->orderByDesc('id')->get(['id', 'name', 'last_used_at', 'expires_at', 'created_at'])
            ->map(fn (PersonalAccessToken $t) => [
                'id' => $t->id,
                'nom' => $t->name,
                'derniere_utilisation' => $t->last_used_at?->toIso8601String(),
                'expire_le' => $t->expires_at?->toIso8601String(),
                'expire' => $t->expires_at !== null && $t->expires_at->isPast(),
                'cree_le' => $t->created_at?->toIso8601String(),
            ]);
    }

    /** @return array{token_id: int, utilisateur: User} */
    public function revoquer(User $acteur, int $tokenId): array
    {
        $token = PersonalAccessToken::query()->where('tokenable_type', User::class)->findOrFail($tokenId);
        $cible = $this->utilisateur((int) $token->tokenable_id);

        $this->verifierDroit($acteur, $cible);

        $token->delete();

        $this->tracer($acteur, $cible, 1, $tokenId);

        return ['token_id' => $tokenId, 'utilisateur' => $cible];
    }

    public function revoquerTous(User $acteur, int $userId): int
    {
        $cible = $this->utilisateur($userId);

        $this->verifierDroit($acteur, $cible);

        $nombre = $cible->tokens()->delete();

        $this->tracer($acteur, $cible, (int) $nombre, null);

        return (int) $nombre;
    }

    private function tracer(User $acteur, User $cible, int $nombre, ?int $tokenId): void
    {
        $this->journal->enregistrer(
            ActivityLog::TOKEN_REVOKED,
            in_array($cible->role, AdminUserService::ROLES_ADMIN, true) ? ActivityLog::WARNING : ActivityLog::INFO,
            $acteur,
            // ancienne_valeur : ce qui a été révoqué (identifiants seulement, jamais la valeur d'un token).
            meta: ['cible_id' => $cible->id, 'cible_role' => $cible->role, 'ancienne_valeur' => $tokenId !== null ? "token #{$tokenId}" : "{$nombre} token(s)"],
        );
    }
}
