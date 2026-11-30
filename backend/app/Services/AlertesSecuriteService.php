<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Alertes de sécurité CALCULÉES à la lecture à partir de activity_logs (aucune table d'alertes).
 * Une alerte est une INFORMATION à vérifier : rien n'est jamais bloqué automatiquement.
 *
 * Dédoublonnage : une alerte = un « épisode » (règle + sujet + première ligne du journal concernée).
 * Son identifiant est stable : relire la liste ne duplique rien et ne change pas les identifiants.
 */
class AlertesSecuriteService
{
    /** Garde-fou mémoire : nombre maximal de lignes de journal examinées par règle. */
    private const MAX_LIGNES = 20000;

    public const ECHECS_CONNEXION = 'ECHECS_CONNEXION';
    public const CONNEXION_ADMIN_INHABITUELLE = 'CONNEXION_ADMIN_INHABITUELLE';
    public const GESTION_ADMINS = 'GESTION_ADMINS';
    public const REFUS_403_REPETES = 'REFUS_403_REPETES';

    /** @return list<array<string, mixed>> triées de la plus récente à la plus ancienne */
    public function alertes(int $heures): array
    {
        $depuis = now()->subHours($heures);

        $alertes = collect();

        if (config('fmexpress.activite.alertes.echecs_connexion.actif')) {
            $alertes = $alertes->concat($this->echecsConnexion($depuis));
        }
        if (config('fmexpress.activite.alertes.connexion_admin_inhabituelle.actif')) {
            $alertes = $alertes->concat($this->connexionsAdminInhabituelles($depuis));
        }
        if (config('fmexpress.activite.alertes.gestion_admins.actif')) {
            $alertes = $alertes->concat($this->gestionAdmins($depuis));
        }
        if (config('fmexpress.activite.alertes.refus_403.actif')) {
            $alertes = $alertes->concat($this->refus403($depuis));
        }

        return $alertes
            ->sortByDesc(fn (array $a) => $a['fin'].'|'.$a['id'])
            ->take((int) config('fmexpress.activite.alertes.max_alertes', 200))
            ->values()
            ->all();
    }

    // ---------- Règle 1 : échecs de connexion répétés (même e-mail OU même IP) ----------

    /** @return Collection<int, array<string, mixed>> */
    private function echecsConnexion(CarbonInterface $depuis): Collection
    {
        $seuil = (int) config('fmexpress.activite.alertes.echecs_connexion.seuil', 5);
        $fenetre = (int) config('fmexpress.activite.alertes.echecs_connexion.fenetre_minutes', 10) * 60;

        $lignes = ActivityLog::query()
            ->where('evenement', ActivityLog::LOGIN_FAILED)->where('created_at', '>=', $depuis)
            ->orderBy('created_at')->orderBy('id')->limit(self::MAX_LIGNES)
            ->get(['id', 'email_saisi', 'ip', 'pays', 'created_at']);

        $alertes = collect();

        foreach (['email' => 'email_saisi', 'ip' => 'ip'] as $type => $colonne) {
            foreach ($lignes->filter(fn ($l) => $l->{$colonne} !== null)->groupBy($colonne) as $valeur => $groupe) {
                foreach ($this->episodes($groupe->values(), fn () => 1, $fenetre, $seuil) as $ep) {
                    $alertes->push($this->alerte(
                        regle: self::ECHECS_CONNEXION, gravite: ActivityLog::WARNING,
                        cle: [$type, $valeur, $ep['premier']->id],
                        message: "{$ep['total']} échecs de connexion en ".($fenetre / 60)." minutes pour ".($type === 'email' ? "l'e-mail" : "l'IP")." {$valeur}.",
                        sujet: ['type' => $type, 'valeur' => (string) $valeur],
                        nombre: $ep['total'], debut: $ep['debut'], fin: $ep['fin'],
                        ip: $type === 'ip' ? (string) $valeur : null,
                        pays: $type === 'ip' ? $ep['premier']->pays : null,
                    ));
                }
            }
        }

        return $alertes;
    }

    // ---------- Règle 2 : connexion admin depuis une IP ou un pays jamais vu ----------

    /** @return Collection<int, array<string, mixed>> */
    private function connexionsAdminInhabituelles(CarbonInterface $depuis): Collection
    {
        $admins = User::query()->whereIn('role', AdminUserService::ROLES_ADMIN)->get(['id', 'prenom', 'nom', 'email', 'role'])->keyBy('id');

        if ($admins->isEmpty()) {
            return collect();
        }

        // Tout l'historique conservé (pas seulement la période) : « jamais vu » se juge sur le passé.
        $connexions = ActivityLog::query()
            ->where('evenement', ActivityLog::LOGIN_SUCCESS)->whereIn('user_id', $admins->keys())
            ->orderBy('id')->limit(self::MAX_LIGNES)
            ->get(['id', 'user_id', 'ip', 'pays', 'created_at']);

        $alertes = collect();

        foreach ($connexions->groupBy('user_id') as $userId => $suite) {
            $ipsVues = [];
            $paysVus = [];
            $premiere = true;

            foreach ($suite as $c) {
                // JAMAIS d'alerte à la toute première connexion connue du compte.
                if (! $premiere && $c->created_at >= $depuis) {
                    $nouvelleIp = $c->ip !== null && ! isset($ipsVues[$c->ip]);
                    $nouveauPays = $c->pays !== null && ! isset($paysVus[$c->pays]);

                    if ($nouvelleIp || $nouveauPays) {
                        $admin = $admins[$userId];
                        $quoi = $nouveauPays ? "un pays jamais vu ({$c->pays}, approximatif)" : 'une adresse IP jamais vue';

                        $alertes->push($this->alerte(
                            regle: self::CONNEXION_ADMIN_INHABITUELLE,
                            gravite: $nouveauPays ? ActivityLog::ALERT : ActivityLog::WARNING,
                            cle: [$userId, $c->id],
                            message: "Connexion de {$admin->prenom} {$admin->nom} ({$admin->role}) depuis {$quoi}. À vérifier : un réseau mobile ou un voyage est possible.",
                            sujet: ['type' => 'utilisateur', 'id' => $admin->id, 'email' => $admin->email, 'role' => $admin->role],
                            nombre: 1, debut: $c->created_at, fin: $c->created_at,
                            ip: $c->ip, pays: $c->pays,
                            extra: ['nouvelle_ip' => $nouvelleIp, 'nouveau_pays' => $nouveauPays],
                        ));
                    }
                }

                $premiere = false;
                $c->ip !== null && $ipsVues[$c->ip] = true;
                $c->pays !== null && $paysVus[$c->pays] = true;
            }
        }

        return $alertes;
    }

    // ---------- Règle 3 : création / suppression d'admin ----------

    /** @return Collection<int, array<string, mixed>> */
    private function gestionAdmins(CarbonInterface $depuis): Collection
    {
        $lignes = ActivityLog::query()
            ->whereIn('evenement', [ActivityLog::ADMIN_CREATED, ActivityLog::ADMIN_DELETED])->where('created_at', '>=', $depuis)
            ->orderBy('id')->limit(self::MAX_LIGNES)
            ->get(['id', 'evenement', 'user_id', 'ip', 'pays', 'meta', 'created_at']);

        $ids = $lignes->flatMap(fn ($l) => [$l->user_id, $l->meta['cible_id'] ?? null])->filter()->unique()->values();
        $users = User::withTrashed()->whereIn('id', $ids)->get(['id', 'prenom', 'nom', 'email'])->keyBy('id');

        return $lignes->map(function (ActivityLog $l) use ($users) {
            $cree = $l->evenement === ActivityLog::ADMIN_CREATED;
            $cible = $users[$l->meta['cible_id'] ?? 0] ?? null;
            $acteur = $users[$l->user_id ?? 0] ?? null;

            return $this->alerte(
                regle: self::GESTION_ADMINS, gravite: ActivityLog::ALERT,
                cle: [$l->id],
                message: ($cree ? 'Administrateur créé' : 'Administrateur supprimé').' : '.($cible ? "{$cible->prenom} {$cible->nom} ({$cible->email})" : 'compte #'.($l->meta['cible_id'] ?? '?'))
                    .' par '.($acteur ? "{$acteur->prenom} {$acteur->nom}" : 'la ligne de commande').'.',
                sujet: ['type' => 'utilisateur', 'id' => $l->meta['cible_id'] ?? null, 'email' => $cible?->email, 'role' => $l->meta['cible_role'] ?? null],
                nombre: 1, debut: $l->created_at, fin: $l->created_at, ip: $l->ip, pays: $l->pays,
                extra: ['action' => $cree ? 'CREATION' : 'SUPPRESSION', 'acteur_id' => $l->user_id],
            );
        })->values();
    }

    // ---------- Règle 4 : refus 403 répétés d'un même compte ----------

    /** @return Collection<int, array<string, mixed>> */
    private function refus403(CarbonInterface $depuis): Collection
    {
        $seuil = (int) config('fmexpress.activite.alertes.refus_403.seuil', 10);
        $fenetre = (int) config('fmexpress.activite.alertes.refus_403.fenetre_minutes', 10) * 60;

        $lignes = ActivityLog::query()
            ->where('evenement', ActivityLog::ACCESS_DENIED)->whereNotNull('user_id')->where('created_at', '>=', $depuis)
            ->orderBy('created_at')->orderBy('id')->limit(self::MAX_LIGNES)
            ->get(['id', 'user_id', 'ip', 'pays', 'occurrences', 'created_at']);

        $users = User::withTrashed()->whereIn('id', $lignes->pluck('user_id')->unique())->get(['id', 'email', 'role'])->keyBy('id');
        $alertes = collect();

        foreach ($lignes->groupBy('user_id') as $userId => $groupe) {
            // Le journal dédoublonne à 1 ligne/minute : on additionne les requêtes réellement refusées.
            foreach ($this->episodes($groupe->values(), fn ($l) => max(1, (int) $l->occurrences), $fenetre, $seuil) as $ep) {
                $user = $users[$userId] ?? null;

                $alertes->push($this->alerte(
                    regle: self::REFUS_403_REPETES, gravite: ActivityLog::WARNING,
                    cle: [$userId, $ep['premier']->id],
                    message: "{$ep['total']} accès refusés (403) en ".($fenetre / 60).' minutes pour le compte '.($user?->email ?? "#{$userId}").'.',
                    sujet: ['type' => 'utilisateur', 'id' => (int) $userId, 'email' => $user?->email, 'role' => $user?->role],
                    nombre: $ep['total'], debut: $ep['debut'], fin: $ep['fin'], ip: $ep['premier']->ip, pays: $ep['premier']->pays,
                ));
            }
        }

        return $alertes;
    }

    // ---------- Outils ----------

    /**
     * Épisodes « au moins $seuil en $fenetre secondes » : fenêtre glissante gloutonne.
     * Un épisode commence à un événement ; ceux de sa fenêtre lui sont rattachés (pas de second
     * épisode pour la même rafale) ; le suivant démarre après la fenêtre.
     *
     * @param  Collection<int, ActivityLog>  $evenements  triés par date croissante
     * @param  callable(ActivityLog): int  $poids
     * @return list<array{premier: ActivityLog, debut: CarbonInterface, fin: CarbonInterface, total: int}>
     */
    private function episodes(Collection $evenements, callable $poids, int $fenetre, int $seuil): array
    {
        $episodes = [];
        $n = $evenements->count();
        $i = 0;

        while ($i < $n) {
            $t0 = $evenements[$i]->created_at->getTimestamp();
            $total = 0;
            $j = $i;

            while ($j < $n && $evenements[$j]->created_at->getTimestamp() <= $t0 + $fenetre) {
                $total += $poids($evenements[$j]);
                $j++;
            }

            if ($total >= $seuil) {
                $episodes[] = ['premier' => $evenements[$i], 'debut' => $evenements[$i]->created_at, 'fin' => $evenements[$j - 1]->created_at, 'total' => $total];
                $i = $j;
            } else {
                $i++;
            }
        }

        return $episodes;
    }

    /**
     * @param  list<scalar|null>  $cle  éléments qui rendent l'identifiant stable
     * @param  array<string, mixed>  $sujet
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function alerte(string $regle, string $gravite, array $cle, string $message, array $sujet, int $nombre,
        CarbonInterface $debut, CarbonInterface $fin, ?string $ip = null, ?string $pays = null, array $extra = []): array
    {
        return [
            'id' => substr(sha1($regle.'|'.implode('|', $cle)), 0, 20),
            'regle' => $regle,
            'gravite' => $gravite,
            'message' => $message,
            'sujet' => $sujet,
            'nombre' => $nombre,
            'ip' => $ip,
            'pays' => $pays,
            'debut' => $debut->toIso8601String(),
            'fin' => $fin->toIso8601String(),
        ] + $extra;
    }
}
