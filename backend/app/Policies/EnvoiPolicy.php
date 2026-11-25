<?php

namespace App\Policies;

use App\Models\Envoi;
use App\Models\User;

class EnvoiPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isClient();
    }

    public function view(User $user, Envoi $envoi): bool
    {
        return $user->isClient() && $user->id === $envoi->user_id;
    }

    public function create(User $user): bool
    {
        return $user->isClient();
    }
}
