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
        // Chemins (api/v1/...) dont la simple consultation est journalisée (SENSITIVE_READ).
        'lectures_sensibles' => [
            'api/v1/admin/admins',
            'api/v1/admin/activity-logs*',
            'api/v1/admin/security/*',
        ],
    ],
];
