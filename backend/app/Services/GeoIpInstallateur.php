<?php

namespace App\Services;

use App\Contracts\VerificateurMmdb;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Installe la base DB-IP City Lite : téléchargement (hôte officiel uniquement, HTTPS, sans
 * redirection), décompression bornée, VÉRIFICATION, puis remplacement atomique.
 * L'ancienne base est conservée (.precedent) ; en cas d'échec elle reste en place, intacte.
 */
class GeoIpInstallateur
{
    public const HOTE = 'download.db-ip.com';

    public function __construct(private VerificateurMmdb $verificateur) {}

    public function cheminBase(): string
    {
        return (string) config('fmexpress.activite.geoip.chemin');
    }

    public function urlPourMois(string $mois): string
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mois)) {
            throw new RuntimeException("Mois invalide : « {$mois} » (format AAAA-MM).");
        }

        return 'https://'.self::HOTE."/free/dbip-city-lite-{$mois}.mmdb.gz";
    }

    /**
     * Télécharge puis installe. Sans $mois : le mois courant, puis le précédent (le fichier du
     * nouveau mois n'est pas toujours publié le 1er).
     *
     * @return array{mois: string, octets: int, type: string, construit_le: string|null, noeuds: int}
     */
    public function installerDepuisTelechargement(?string $mois = null): array
    {
        $candidats = $mois ? [$mois] : [now()->utc()->format('Y-m'), now()->utc()->subMonthNoOverflow()->format('Y-m')];
        $dossier = $this->dossierTemporaire();

        try {
            foreach ($candidats as $candidat) {
                $gz = $dossier.'/base.mmdb.gz';

                if ($this->telecharger($this->urlPourMois($candidat), $gz)) {
                    $mmdb = $dossier.'/base.mmdb';
                    $this->decompresser($gz, $mmdb);

                    return ['mois' => $candidat] + $this->installer($mmdb);
                }
            }

            throw new RuntimeException('Aucun fichier trouvé pour '.implode(' ni ', $candidats).' sur '.self::HOTE.'.');
        } finally {
            $this->supprimerDossier($dossier);
        }
    }

    /**
     * Installe un fichier téléchargé à la main (.mmdb ou .mmdb.gz).
     *
     * @return array{mois: string, octets: int, type: string, construit_le: string|null, noeuds: int}
     */
    public function installerDepuisFichier(string $source): array
    {
        if (! is_file($source) || ! is_readable($source)) {
            throw new RuntimeException("Fichier introuvable ou illisible : {$source}");
        }

        $dossier = $this->dossierTemporaire();

        try {
            $mmdb = $dossier.'/base.mmdb';

            if (str_ends_with(strtolower($source), '.gz')) {
                $this->decompresser($source, $mmdb);
            } elseif (! copy($source, $mmdb)) {
                throw new RuntimeException('Copie du fichier impossible.');
            }

            return ['mois' => 'manuel'] + $this->installer($mmdb);
        } finally {
            $this->supprimerDossier($dossier);
        }
    }

    /**
     * Vérifie le fichier puis remplace la base. Le fichier courant n'est touché QU'APRÈS une vérification réussie.
     *
     * @return array{octets: int, type: string, construit_le: string|null, noeuds: int}
     */
    public function installer(string $mmdbTemporaire): array
    {
        $taille = (int) filesize($mmdbTemporaire);
        $min = (int) config('fmexpress.activite.geoip.taille_min_octets');

        if ($taille < $min) {
            throw new RuntimeException("Fichier trop petit ({$taille} octets, minimum {$min}) : téléchargement incomplet ou page d'erreur.");
        }

        $infos = $this->verificateur->verifier($mmdbTemporaire);

        $cible = $this->cheminBase();
        $dossierCible = dirname($cible);

        if (! is_dir($dossierCible) && ! mkdir($dossierCible, 0750, true) && ! is_dir($dossierCible)) {
            throw new RuntimeException("Impossible de créer le dossier {$dossierCible}.");
        }

        // Fichier intermédiaire dans le dossier cible : même volume, donc rename() atomique.
        $intermediaire = $dossierCible.'/.installation-'.Str::random(8).'.mmdb';

        try {
            if (! copy($mmdbTemporaire, $intermediaire)) {
                throw new RuntimeException('Écriture dans le dossier de la base impossible.');
            }

            chmod($intermediaire, 0640);

            if (is_file($cible)) {
                copy($cible, $cible.'.precedent');   // garde l'ancienne version pour un retour arrière
            }

            if (! rename($intermediaire, $cible)) {
                throw new RuntimeException('Remplacement de la base impossible.');
            }
        } finally {
            if (is_file($intermediaire)) {
                @unlink($intermediaire);
            }
        }

        return ['octets' => $taille] + $infos;
    }

    private function telecharger(string $url, string $destination): bool
    {
        if (parse_url($url, PHP_URL_HOST) !== self::HOTE || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new RuntimeException('Hôte de téléchargement non autorisé.');
        }

        $reponse = Http::withOptions([
            'sink' => $destination,
            'timeout' => 1200,
            'connect_timeout' => 20,
            'allow_redirects' => false,   // le lien officiel est direct : une redirection est suspecte
        ])->get($url);

        if ($reponse->status() === 404) {
            @unlink($destination);

            return false;
        }

        if (! $reponse->successful()) {
            @unlink($destination);

            throw new RuntimeException("Téléchargement refusé (HTTP {$reponse->status()}) : {$url}");
        }

        return true;
    }

    /** Décompression en flux, bornée en taille. */
    private function decompresser(string $gz, string $destination): void
    {
        $max = (int) config('fmexpress.activite.geoip.taille_max_octets');
        $entree = @gzopen($gz, 'rb');

        if ($entree === false) {
            throw new RuntimeException('Fichier .gz illisible.');
        }

        $sortie = fopen($destination, 'wb');
        $total = 0;

        try {
            while (! gzeof($entree)) {
                $bloc = gzread($entree, 1024 * 1024);

                if ($bloc === false) {
                    throw new RuntimeException('Décompression interrompue : archive corrompue.');
                }

                $total += strlen($bloc);

                if ($total > $max) {
                    throw new RuntimeException('Fichier décompressé trop volumineux : opération annulée.');
                }

                fwrite($sortie, $bloc);
            }
        } finally {
            gzclose($entree);
            fclose($sortie);
        }
    }

    private function dossierTemporaire(): string
    {
        $dossier = storage_path('app/geoip-tmp-'.Str::random(10));

        if (! mkdir($dossier, 0700, true) && ! is_dir($dossier)) {
            throw new RuntimeException("Impossible de créer le dossier temporaire {$dossier}.");
        }

        return $dossier;
    }

    private function supprimerDossier(string $dossier): void
    {
        foreach (glob($dossier.'/{,.}*', GLOB_BRACE) ?: [] as $fichier) {
            if (is_file($fichier)) {
                @unlink($fichier);
            }
        }

        @rmdir($dossier);
    }
}
