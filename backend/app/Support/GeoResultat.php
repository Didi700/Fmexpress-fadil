<?php

namespace App\Support;

/** Résultat d'une géolocalisation d'IP. La ville est APPROXIMATIVE (base gratuite). */
final readonly class GeoResultat
{
    public const OK = 'OK';
    public const INCONNU = 'INCONNU';            // IP publique absente de la base
    public const PRIVE = 'PRIVE';                // IP privée / locale : jamais géolocalisée
    public const INDISPONIBLE = 'INDISPONIBLE';  // base absente ou illisible

    public function __construct(
        public string $statut,
        public ?string $pays = null,   // code ISO 3166-1 alpha-2
        public ?string $ville = null,
    ) {}

    /** @return array{statut: string, pays: string|null, ville: string|null} */
    public function toArray(): array
    {
        return ['statut' => $this->statut, 'pays' => $this->pays, 'ville' => $this->ville];
    }

    /** @param array<string, mixed> $donnees */
    public static function fromArray(array $donnees): self
    {
        return new self((string) ($donnees['statut'] ?? self::INCONNU), $donnees['pays'] ?? null, $donnees['ville'] ?? null);
    }
}
