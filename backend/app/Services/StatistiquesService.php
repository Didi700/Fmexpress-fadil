<?php

namespace App\Services;

use App\Models\Envoi;
use App\Models\User;
use App\Support\SqlDate;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

class StatistiquesService
{
    /**
     * Deux chiffres d'affaires (décisions validées) :
     *  - encaissé  : envois dont le paiement est PAYE (REMBOURSE et EN_ATTENTE exclus) ;
     *  - potentiel : tous les envois hors ANNULEE.
     *
     * @return array{encaisse: float, potentiel: float}
     */
    public function chiffreAffaires(?CarbonInterface $debut = null, ?CarbonInterface $fin = null, ?int $userId = null): array
    {
        $base = fn () => Envoi::query()
            ->when($debut, fn ($q) => $q->where('created_at', '>=', $debut))
            ->when($fin, fn ($q) => $q->where('created_at', '<=', $fin))
            ->when($userId, fn ($q) => $q->where('user_id', $userId));

        return [
            'encaisse' => round((float) $base()->where('statut_paiement', 'PAYE')->sum('prix_total'), 2),
            'potentiel' => round((float) $base()->where('statut', '!=', 'ANNULEE')->sum('prix_total'), 2),
        ];
    }

    /**
     * Rapport statistique. Les « globaux » portent sur toute la vie de la plateforme ;
     * toutes les autres sections portent sur la période [début du mois $debut ; fin du mois $fin].
     * Convention : poids, panier moyen, nombres d'envois par mois, catégories et top clients
     * excluent les envois ANNULEE.
     *
     * @return array<string, mixed>
     */
    public function rapport(CarbonImmutable $debut, CarbonImmutable $fin): array
    {
        $debut = $debut->startOfMonth();
        $fin = $fin->endOfMonth();

        return [
            'periode' => ['mois_debut' => $debut->format('Y-m'), 'mois_fin' => $fin->format('Y-m')],
            'globaux' => $this->globaux(),
            'revenus_par_mois' => $this->revenusParMois($debut, $fin),
            'par_statut' => $this->repartition('statut', config('fmexpress.statuts'), $debut, $fin),
            'par_mode' => $this->repartition('mode_livraison', array_map(fn ($m) => $m['label'], config('fmexpress.modes_livraison')), $debut, $fin),
            'par_categorie' => $this->parCategorie($debut, $fin),
            'top_clients' => $this->topClients($debut, $fin),
        ];
    }

    /** @return array<string, int|float> */
    private function globaux(): array
    {
        $horsAnnules = Envoi::query()->where('statut', '!=', 'ANNULEE');
        $nombre = (clone $horsAnnules)->count();
        $potentiel = (float) (clone $horsAnnules)->sum('prix_total');
        $ca = $this->chiffreAffaires();

        return [
            'total_envois' => Envoi::count(),
            'envois_annules' => Envoi::where('statut', 'ANNULEE')->count(),
            'total_clients' => User::where('role', 'CLIENT')->count(),
            'ca_encaisse' => $ca['encaisse'],
            'ca_potentiel' => $ca['potentiel'],
            'poids_total_kg' => round((float) (clone $horsAnnules)->sum('poids_kg'), 2),
            'panier_moyen' => $nombre > 0 ? round($potentiel / $nombre, 2) : 0.0,
        ];
    }

    /**
     * Un élément par mois de la période, les mois sans envoi valent 0.
     *
     * @return list<array<string, mixed>>
     */
    private function revenusParMois(CarbonImmutable $debut, CarbonImmutable $fin): array
    {
        $annee = SqlDate::annee('created_at');
        $mois = SqlDate::mois('created_at');

        $lignes = Envoi::query()
            ->selectRaw("{$annee} as annee, {$mois} as mois,
                SUM(CASE WHEN statut <> 'ANNULEE' THEN prix_total ELSE 0 END) as potentiel,
                SUM(CASE WHEN statut_paiement = 'PAYE' THEN prix_total ELSE 0 END) as encaisse,
                SUM(CASE WHEN statut <> 'ANNULEE' THEN 1 ELSE 0 END) as nombre")
            ->whereBetween('created_at', [$debut, $fin])
            ->groupByRaw("{$annee}, {$mois}")
            ->get()
            ->keyBy(fn ($l) => sprintf('%04d-%02d', $l->annee, $l->mois));

        $resultat = [];

        foreach (CarbonPeriod::create($debut, '1 month', $fin) as $date) {
            $cle = $date->format('Y-m');
            $l = $lignes->get($cle);

            $resultat[] = [
                'mois' => $cle,
                'label' => $date->format('m/Y'),
                'nombre_envois' => $l ? (int) $l->nombre : 0,
                'ca_potentiel' => $l ? round((float) $l->potentiel, 2) : 0.0,
                'ca_encaisse' => $l ? round((float) $l->encaisse, 2) : 0.0,
            ];
        }

        return $resultat;
    }

    /**
     * @param  array<string, string>  $valeurs  clé => libellé (toutes les clés sont renvoyées, à 0 si absentes)
     * @return list<array<string, mixed>>
     */
    private function repartition(string $colonne, array $valeurs, CarbonImmutable $debut, CarbonImmutable $fin): array
    {
        $lignes = Envoi::query()
            ->selectRaw("{$colonne} as cle, COUNT(*) as nombre, SUM(prix_total) as total")
            ->whereBetween('created_at', [$debut, $fin])
            ->groupBy($colonne)
            ->get()
            ->keyBy('cle');

        return collect($valeurs)->map(fn ($label, $cle) => [
            $colonne => $cle,
            'label' => $label,
            'nombre' => (int) ($lignes[$cle]->nombre ?? 0),
            'total' => round((float) ($lignes[$cle]->total ?? 0), 2),
        ])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function parCategorie(CarbonImmutable $debut, CarbonImmutable $fin): array
    {
        return DB::table('lignes_envoi')
            ->join('envois', 'envois.id', '=', 'lignes_envoi.envoi_id')
            ->where('envois.statut', '!=', 'ANNULEE')
            ->whereBetween('envois.created_at', [$debut, $fin])
            ->selectRaw('lignes_envoi.categorie_produit as categorie, COUNT(*) as lignes, SUM(lignes_envoi.quantite) as quantite, SUM(lignes_envoi.prix_total) as total')
            ->groupBy('lignes_envoi.categorie_produit')
            ->orderByDesc('total')
            ->orderBy('categorie')
            ->get()
            ->map(fn ($l) => [
                'categorie' => $l->categorie,
                'label' => config("fmexpress.categories.{$l->categorie}.label", $l->categorie),
                'lignes' => (int) $l->lignes,
                'quantite' => (int) $l->quantite,
                'total' => round((float) $l->total, 2),
            ])->all();
    }

    /** @return list<array<string, mixed>> */
    private function topClients(CarbonImmutable $debut, CarbonImmutable $fin): array
    {
        return Envoi::query()
            ->join('users', 'users.id', '=', 'envois.user_id')
            ->where('envois.statut', '!=', 'ANNULEE')
            ->whereBetween('envois.created_at', [$debut, $fin])
            ->selectRaw('users.id, users.prenom, users.nom, users.email, COUNT(*) as nombre, SUM(envois.prix_total) as total')
            ->groupBy('users.id', 'users.prenom', 'users.nom', 'users.email')
            ->orderByDesc('total')
            ->orderBy('users.id')
            ->limit(5)
            ->get()
            ->map(fn ($c) => [
                'id' => (int) $c->id,
                'nom' => "{$c->prenom} {$c->nom}",
                'email' => $c->email,
                'nombre_envois' => (int) $c->nombre,
                'total' => round((float) $c->total, 2),
            ])->all();
    }
}
