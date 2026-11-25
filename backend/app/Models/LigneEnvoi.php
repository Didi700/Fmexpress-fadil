<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LigneEnvoi extends Model
{
    use HasFactory;

    protected $table = 'lignes_envoi';

    protected $fillable = [
        'envoi_id',
        'categorie_produit',
        'quantite',
        'poids_unitaire',
        'poids_total',
        'prix_unitaire',
        'prix_total',
        'description',
    ];

    protected $casts = [
        'quantite' => 'integer',
        'poids_unitaire' => 'decimal:2',
        'poids_total' => 'decimal:2',
        'prix_unitaire' => 'decimal:2',
        'prix_total' => 'decimal:2',
    ];

    public function envoi(): BelongsTo
    {
        return $this->belongsTo(Envoi::class);
    }

    public function getCategorieLabel(): string
    {
        return config('fmexpress.categories.'.$this->categorie_produit.'.label', $this->categorie_produit);
    }
}
