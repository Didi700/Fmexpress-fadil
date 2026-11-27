<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    // Événements
    public const LOGIN_SUCCESS = 'LOGIN_SUCCESS';
    public const LOGIN_FAILED = 'LOGIN_FAILED';
    public const LOGIN_THROTTLED = 'LOGIN_THROTTLED';
    public const LOGOUT = 'LOGOUT';
    public const REGISTER = 'REGISTER';
    public const PASSWORD_CHANGED = 'PASSWORD_CHANGED';
    public const ADMIN_CREATED = 'ADMIN_CREATED';
    public const ADMIN_DELETED = 'ADMIN_DELETED';
    public const ENVOI_STATUT = 'ENVOI_STATUT';
    public const ENVOI_PAIEMENT = 'ENVOI_PAIEMENT';
    public const ACCESS_DENIED = 'ACCESS_DENIED';
    public const UNAUTHENTICATED = 'UNAUTHENTICATED';
    public const RATE_LIMITED = 'RATE_LIMITED';
    public const ADMIN_ACTION = 'ADMIN_ACTION';
    public const SENSITIVE_READ = 'SENSITIVE_READ';

    // Gravités
    public const INFO = 'INFO';
    public const WARNING = 'WARNING';
    public const ALERT = 'ALERT';

    /**
     * LISTE BLANCHE STRICTE des clés de `meta`. Toute autre clé est écartée, et seules les valeurs
     * scalaires (tronquées à 100 caractères) sont conservées : jamais de contenu de requête.
     */
    public const META_AUTORISEES = [
        'envoi_id',
        'ancienne_valeur',
        'nouvelle_valeur',
        'cible_id',
        'cible_role',
        'role',
        'limiteur',
        'source',
    ];

    protected $fillable = [
        'user_id', 'email_saisi', 'evenement', 'gravite', 'ip', 'user_agent', 'methode', 'chemin',
        'statut_http', 'device_name', 'pays', 'ville', 'geo_statut', 'meta',
    ];

    protected function casts(): array
    {
        return ['meta' => 'array', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
