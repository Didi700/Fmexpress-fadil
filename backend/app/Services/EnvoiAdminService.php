<?php

namespace App\Services;

use App\Exceptions\ActionInterditeException;
use App\Models\Envoi;
use App\Models\ActivityLog;
use App\Models\EnvoiLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class EnvoiAdminService
{
    public function __construct(private ActivityLogger $journal) {}

    /** Statuts finaux : seul un SUPER_ADMIN peut encore changer le statut. */
    public const STATUTS_VERROUILLES = ['LIVRE', 'ANNULEE'];

    /**
     * @return bool true si le statut a changé (et a été journalisé), false si inchangé
     *
     * @throws ActionInterditeException
     */
    public function changerStatut(int $envoiId, string $nouveau, User $admin): bool
    {
        return $this->changer($envoiId, 'statut', 'Changement de statut', $nouveau, $admin, true);
    }

    /**
     * Le paiement n'est PAS verrouillé : un ADMIN doit pouvoir passer un envoi annulé en REMBOURSE.
     *
     * @return bool true si le paiement a changé (et a été journalisé)
     */
    public function changerPaiement(int $envoiId, string $nouveau, User $admin): bool
    {
        return $this->changer($envoiId, 'statut_paiement', 'Changement statut paiement', $nouveau, $admin, false);
    }

    private function changer(int $envoiId, string $champ, string $action, string $nouveau, User $admin, bool $verrouiller): bool
    {
        $resultat = DB::transaction(function () use ($envoiId, $champ, $action, $nouveau, $admin, $verrouiller) {
            // Relecture sous verrou : l'ancienne valeur journalisée est celle réellement remplacée,
            // même si deux admins agissent en même temps.
            $envoi = Envoi::query()->whereKey($envoiId)->lockForUpdate()->firstOrFail();
            $ancien = $envoi->{$champ};

            if ($verrouiller && in_array($ancien, self::STATUTS_VERROUILLES, true) && ! $admin->isSuperAdmin()) {
                $label = config('fmexpress.statuts.'.$ancien, $ancien);

                throw new ActionInterditeException("Cet envoi est « {$label} » : seul un super admin peut modifier son statut.");
            }

            if ($ancien === $nouveau) {
                return null;
            }

            $envoi->{$champ} = $nouveau;
            $envoi->save();

            EnvoiLog::create([
                'envoi_id' => $envoi->id,
                'admin_id' => $admin->id,
                'action' => $action,
                'ancienne_valeur' => $ancien,
                'nouvelle_valeur' => $nouveau,
            ]);

            return $ancien;
        });

        if ($resultat === null) {
            return false;
        }

        // Journal de sécurité, après le commit : envoi_logs reste le journal métier de référence.
        $this->journal->enregistrer(
            $champ === 'statut' ? ActivityLog::ENVOI_STATUT : ActivityLog::ENVOI_PAIEMENT,
            user: $admin,
            meta: ['envoi_id' => $envoiId, 'ancienne_valeur' => $resultat, 'nouvelle_valeur' => $nouveau],
        );

        return true;
    }
}
