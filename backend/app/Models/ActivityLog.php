<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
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
    public const TOKEN_REVOKED = 'TOKEN_REVOKED';

    public const EVENEMENTS = [
        self::LOGIN_SUCCESS, self::LOGIN_FAILED, self::LOGIN_THROTTLED, self::LOGOUT, self::REGISTER,
        self::PASSWORD_CHANGED, self::ADMIN_CREATED, self::ADMIN_DELETED, self::ENVOI_STATUT, self::ENVOI_PAIEMENT,
        self::ACCESS_DENIED, self::UNAUTHENTICATED, self::RATE_LIMITED, self::ADMIN_ACTION, self::SENSITIVE_READ,
        self::TOKEN_REVOKED,
    ];

    // Plateformes, DÉDUITES du user_agent (indicatif, falsifiable) : navigateur = « Mozilla/… »,
    // application Android (React Native) = « okhttp/… », application iOS = « … CFNetwork/… Darwin/… ».
    public const PLATEFORMES = ['android', 'ios', 'web', 'autre'];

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
        'statut_http', 'occurrences', 'device_name', 'pays', 'ville', 'geo_statut', 'meta',
    ];

    protected function casts(): array
    {
        return ['meta' => 'array', 'created_at' => 'datetime'];
    }

    /**
     * Mots-clés de device_name (nom d'appareil envoyé à la connexion), PRIORITAIRES sur le user_agent
     * quand ils sont reconnus. Un device_name inconnu ou absent laisse la décision au user_agent.
     */
    private const MOTS_DEVICE = [
        'android' => ['android'],
        'ios' => ['iphone', 'ipad', 'ios'],
        'web' => ['web', 'browser', 'navigateur'],
    ];

    public static function plateforme(?string $userAgent, ?string $deviceName = null): string
    {
        $device = mb_strtolower((string) $deviceName);

        foreach (self::MOTS_DEVICE as $plateforme => $mots) {
            foreach ($mots as $mot) {
                if ($device !== '' && str_contains($device, $mot)) {
                    return $plateforme;
                }
            }
        }

        $ua = mb_strtolower((string) $userAgent);

        return match (true) {
            str_starts_with($ua, 'mozilla') => 'web',
            str_contains($ua, 'okhttp') => 'android',
            str_contains($ua, 'cfnetwork') || str_contains($ua, 'darwin') => 'ios',
            default => 'autre',
        };
    }

    /** Même règle que plateforme(), en SQL (LOWER + LIKE : identique sur MySQL, PostgreSQL et SQLite). Valeurs constantes uniquement. */
    public function scopePlateforme(Builder $query, string $plateforme): void
    {
        $dev = "LOWER(COALESCE(device_name, ''))";
        $ua = 'LOWER(user_agent)';

        $deviceEst = fn (string $p) => '('.implode(' OR ', array_map(fn ($m) => "{$dev} LIKE '%{$m}%'", self::MOTS_DEVICE[$p])).')';
        $deviceReconnu = '('.implode(' OR ', array_map($deviceEst, array_keys(self::MOTS_DEVICE))).')';

        $uaEst = [
            'web' => "{$ua} LIKE 'mozilla%'",
            'android' => "{$ua} NOT LIKE 'mozilla%' AND {$ua} LIKE '%okhttp%'",
            'ios' => "{$ua} NOT LIKE 'mozilla%' AND ({$ua} LIKE '%cfnetwork%' OR {$ua} LIKE '%darwin%')",
            'autre' => "({$ua} IS NULL OR ({$ua} NOT LIKE 'mozilla%' AND {$ua} NOT LIKE '%okhttp%' AND {$ua} NOT LIKE '%cfnetwork%' AND {$ua} NOT LIKE '%darwin%'))",
        ];

        $plateforme = array_key_exists($plateforme, $uaEst) ? $plateforme : 'autre';

        $query->whereRaw($plateforme === 'autre'
            ? "(NOT {$deviceReconnu} AND {$uaEst['autre']})"
            : "({$deviceEst($plateforme)} OR (NOT {$deviceReconnu} AND ({$uaEst[$plateforme]})))");
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
