<?php

return [
    'identite' => [
        'nom' => 'FMEXPRESS',
        'slogan' => 'The Bridge of Nations',
        'sous_titre' => 'FRANCE ⟷ BÉNIN',
    ],

    'assurance_taux' => 0.02,

    'modes_livraison' => [
        'EXPRESS' => [
            'label' => 'Express',
            'delai' => '7-10 jours ouvrés',
            'multiplicateur' => 1,
        ],
        'URGENTE' => [
            'label' => 'Urgente',
            'delai' => '3-5 jours ouvrés',
            'multiplicateur' => 1.5,
        ],
    ],

    /*
    | forfait = true  → prix × quantité
    | forfait = false → prix × poids (kg)
    */
    'categories' => [
        'TELEPHONE' => [
            'label' => 'Téléphone portable',
            'prix' => 60,
            'forfait' => true,
        ],
        'MONTRE' => [
            'label' => 'Montre connectée',
            'prix' => 40,
            'forfait' => true,
        ],
        'ECOUTEURS' => [
            'label' => 'Écouteurs/Casque',
            'prix' => 45,
            'forfait' => true,
        ],
        'APPAREIL_PHOTO' => [
            'label' => 'Appareil photo',
            'prix' => 100,
            'forfait' => true,
        ],
        'ORDINATEUR_PORTABLE' => [
            'label' => 'Ordinateur portable',
            'prix' => 35,
            'forfait' => false,
        ],
        'ORDINATEUR_BUREAU' => [
            'label' => 'Ordinateur de bureau',
            'prix' => 40,
            'forfait' => false,
        ],
        'CONSOLE_JEU' => [
            'label' => 'Console de jeu',
            'prix' => 40,
            'forfait' => false,
        ],
        'STANDARD' => [
            'label' => 'Produit standard',
            'prix' => 15,
            'forfait' => false,
        ],
        'DOCUMENT' => [
            'label' => 'Document',
            'prix' => 10,
            'forfait' => false,
        ],
    ],

    'statuts' => [
        'EN_ATTENTE_CONFIRMATION' => 'En attente de confirmation',
        'CONFIRMEE' => 'Confirmée',
        'RECUPERE' => 'Récupéré',
        'EN_PREPARATION' => 'En préparation',
        'EN_TRANSIT' => 'En transit',
        'ARRIVE_BENIN' => 'Arrivé au Bénin',
        'EN_LIVRAISON' => 'En livraison',
        'LIVRE' => 'Livré',
        'ANNULEE' => 'Annulée',
    ],

    'statuts_paiement' => [
        'EN_ATTENTE' => 'En attente',
        'PAYE' => 'Payé',
        'REMBOURSE' => 'Remboursé',
    ],

    'pagination' => 10,

    'activite' => [
        // Géolocalisation des IP du journal : base hors ligne DB-IP City Lite (.mmdb, ignorée par git).
        // Licence CC BY 4.0 : afficher « IP Geolocation by DB-IP » (lien https://db-ip.com) partout où pays/ville sont montrés.
        'geoip' => [
            'actif' => env('GEOIP_ENABLED', true),
            'chemin' => env('GEOIP_DATABASE_PATH', storage_path('app/geoip/dbip-city-lite.mmdb')),
            'cache_jours' => 30,
            'taille_min_octets' => 5 * 1024 * 1024,        // un vrai fichier fait ~100+ Mo
            'taille_max_octets' => 1536 * 1024 * 1024,     // garde-fou anti « bombe de décompression »
            // Texte à afficher (et renvoyé par l'API dans le champ « attribution ») quand pays/ville sont montrés.
            'attribution' => [
                'texte' => 'IP Geolocation by DB-IP',
                'url' => 'https://db-ip.com',
                'note' => 'Localisation approximative (pays et ville déduits de l\'adresse IP, à titre indicatif).',
            ],
        ],

        // Conservation du journal : purge quotidienne (php artisan activity:purge), par lots.
        'retention_jours' => 90,
        'purge_lot' => 1000,

        // Alertes de sécurité (GET /admin/security/alerts). Une alerte est une INFORMATION à vérifier,
        // jamais un blocage : le pays déduit d'une IP est un indice, pas une preuve (réseaux mobiles partagés).
        'alertes' => [
            'periode_defaut_heures' => 24,
            'periode_max_heures' => 24 * 30,
            'max_alertes' => 200,

            // 1) Échecs de connexion répétés pour un même e-mail OU une même IP.
            'echecs_connexion' => ['actif' => true, 'seuil' => 5, 'fenetre_minutes' => 10],
            // 2) Connexion ADMIN / SUPER_ADMIN depuis une IP ou un pays jamais vu pour ce compte (jamais à la 1re connexion).
            'connexion_admin_inhabituelle' => ['actif' => true],
            // 3) Création ou suppression d'un administrateur.
            'gestion_admins' => ['actif' => true],
            // 4) Refus 403 répétés d'un même compte.
            'refus_403' => ['actif' => true, 'seuil' => 10, 'fenetre_minutes' => 10],
        ],

        // Chemins (api/v1/...) dont la simple consultation est journalisée (SENSITIVE_READ).
        'lectures_sensibles' => [
            'api/v1/admin/admins',
            'api/v1/admin/activity-logs*',
            'api/v1/admin/security/*',
        ],
    ],
];
