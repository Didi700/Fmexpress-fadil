<?php

namespace App\Console\Commands;

use App\Services\GeoIpInstallateur;
use Illuminate\Console\Command;
use Throwable;

class GeoIpUpdate extends Command
{
    protected $signature = 'geoip:update
        {--accept-license : Accepte la licence DB-IP Lite (CC BY 4.0) sans confirmation interactive}
        {--month= : Mois précis à télécharger (AAAA-MM) ; par défaut le mois courant puis le précédent}
        {--from-file= : Installe un fichier .mmdb ou .mmdb.gz déjà téléchargé à la main}';

    protected $description = 'Télécharge (ou installe depuis un fichier) la base DB-IP City Lite, la vérifie, puis remplace l\'ancienne';

    public function handle(GeoIpInstallateur $installateur): int
    {
        $this->line('Base : DB-IP « IP to City Lite » — licence Creative Commons Attribution 4.0 (CC BY 4.0).');
        $this->line('Attribution OBLIGATOIRE : citer DB-IP.com, et afficher le lien « IP Geolocation by DB-IP »');
        $this->line('(https://db-ip.com) sur chaque page ou écran qui montre un pays ou une ville issus de la base.');
        $this->line('Conditions : https://db-ip.com/db/download/ip-to-city-lite');
        $this->newLine();

        try {
            if ($fichier = $this->option('from-file')) {
                $resultat = $installateur->installerDepuisFichier($fichier);
            } else {
                if (! $this->option('accept-license') && ! $this->licenceAcceptee()) {
                    $this->error('Licence non acceptée : rien n\'a été téléchargé.');

                    return self::FAILURE;
                }

                $this->info('Téléchargement depuis download.db-ip.com (fichier d\'environ 120 Mo, patientez)…');
                $resultat = $installateur->installerDepuisTelechargement($this->option('month') ?: null);
            }
        } catch (Throwable $e) {
            $this->error('Échec : '.$e->getMessage());
            $this->line('L\'ancienne base (si elle existe) n\'a pas été modifiée.');

            return self::FAILURE;
        }

        $this->info('Base installée et vérifiée.');
        $this->table(['Source', 'Type', 'Construite le', 'Taille', 'Fichier'], [[
            $resultat['mois'], $resultat['type'], $resultat['construit_le'] ?? 'inconnue',
            round($resultat['octets'] / 1048576, 1).' Mo', $installateur->cheminBase(),
        ]]);

        return self::SUCCESS;
    }

    private function licenceAcceptee(): bool
    {
        if (! $this->input->isInteractive()) {
            $this->error('Mode non interactif : ajoutez --accept-license pour accepter explicitement la licence.');

            return false;
        }

        return $this->confirm('Acceptez-vous la licence CC BY 4.0 et l\'obligation d\'attribution à DB-IP.com ?', false);
    }
}
