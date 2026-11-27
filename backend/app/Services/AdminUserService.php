<?php

namespace App\Services;

use App\Exceptions\OperationImpossibleException;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AdminUserService
{
    public const ROLES_ADMIN = ['ADMIN', 'SUPER_ADMIN'];

    public function __construct(private ActivityLogger $journal) {}

    /**
     * @param  array{prenom: string, nom: string, email: string, password: string, role: string, telephone?: string|null}  $donnees
     */
    public function creer(array $donnees, ?User $acteur = null, ?string $source = null): User
    {
        // Mot de passe en clair : il est hashé par le cast `hashed` du modèle.
        $admin = User::create([
            'prenom' => $donnees['prenom'],
            'nom' => $donnees['nom'],
            'email' => $donnees['email'],
            'password' => $donnees['password'],
            'telephone' => $donnees['telephone'] ?? null,
            'role' => $donnees['role'],
        ]);

        $this->journal->enregistrer(
            ActivityLog::ADMIN_CREATED, ActivityLog::ALERT, $acteur,
            meta: ['cible_id' => $admin->id, 'cible_role' => $admin->role, 'source' => $source],
        );

        return $admin;
    }

    /**
     * Suppression logique : les tokens sont révoqués, l'historique (envoi_logs, activity_logs)
     * est conservé et l'email reste réservé.
     *
     * @throws OperationImpossibleException
     */
    public function supprimer(User $acteur, int $cibleId): User
    {
        $cible = DB::transaction(function () use ($acteur, $cibleId) {
            // Verrou sur tous les super admins actifs : deux suppressions simultanées sont
            // sérialisées, donc deux super admins ne peuvent pas se supprimer mutuellement.
            $superAdmins = User::query()->where('role', 'SUPER_ADMIN')->lockForUpdate()->get();

            $cible = User::query()->whereIn('role', self::ROLES_ADMIN)->whereKey($cibleId)->lockForUpdate()->firstOrFail();

            if ($cible->id === $acteur->id) {
                throw new OperationImpossibleException('Vous ne pouvez pas supprimer votre propre compte.');
            }

            if ($cible->role === 'SUPER_ADMIN' && $superAdmins->count() <= 1) {
                throw new OperationImpossibleException('Impossible de supprimer le dernier super admin.');
            }

            $cible->tokens()->delete();
            $cible->delete();

            return $cible;
        });

        // Après le commit (voir ActivityLogger).
        $this->journal->enregistrer(
            ActivityLog::ADMIN_DELETED, ActivityLog::ALERT, $acteur,
            meta: ['cible_id' => $cible->id, 'cible_role' => $cible->role],
        );

        return $cible;
    }
}
