<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Envoi extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'numero_suivi',
        'expediteur_ville',
        'expediteur_adresse',
        'expediteur_code_postal',
        'destinataire_nom',
        'destinataire_telephone',
        'destinataire_adresse',
        'destinataire_ville',
        'type_colis',
        'poids_kg',
        'longueur_cm',
        'largeur_cm',
        'hauteur_cm',
        'description_contenu',
        'valeur_declaree',
        'photo_colis_1',
        'photo_colis_2',
        'photo_colis_3',
        'mode_livraison',
        'assurance',
        'prix_base',
        'prix_assurance',
        'prix_total',
        'statut',
        'statut_paiement',
    ];

    protected $casts = [
        'assurance' => 'boolean',
        'poids_kg' => 'decimal:2',
        'valeur_declaree' => 'decimal:2',
        'prix_base' => 'decimal:2',
        'prix_assurance' => 'decimal:2',
        'prix_total' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(LigneEnvoi::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(EnvoiLog::class);
    }

    /**
     * Génère un numéro FMYYYYMM####. À appeler dans une transaction (lock).
     */
    public static function generateNumeroSuivi(): string
    {
        $prefix = 'FM'.date('Y').date('m');

        $last = self::query()
            ->where('numero_suivi', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('numero_suivi')
            ->value('numero_suivi');

        $sequence = $last ? ((int) substr($last, -4)) + 1 : 1;

        if ($sequence > 9999) {
            throw new \RuntimeException('Limite de 9999 envois par mois atteinte pour le numéro de suivi.');
        }

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    public function getStatusLabelAttribute(): string
    {
        return config('fmexpress.statuts.'.$this->statut, $this->statut);
    }

    public function getPaiementLabelAttribute(): string
    {
        return config('fmexpress.statuts_paiement.'.$this->statut_paiement, $this->statut_paiement);
    }
}
