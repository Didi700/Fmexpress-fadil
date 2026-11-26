<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EnvoiLog extends Model
{
    protected $table = 'envoi_logs';

    protected $fillable = [
        'envoi_id',
        'admin_id',
        'action',
        'ancienne_valeur',
        'nouvelle_valeur',
    ];

    public function envoi(): BelongsTo
    {
        return $this->belongsTo(Envoi::class);
    }

    public function admin(): BelongsTo
    {
        // withTrashed : l'historique garde le nom d'un admin supprimé.
        return $this->belongsTo(User::class, 'admin_id')->withTrashed();
    }
}
