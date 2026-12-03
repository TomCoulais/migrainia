<?php

namespace App\Policies;

use App\Models\Migraine;
use App\Models\User;

/**
 * Équivalent d'un Voter Symfony : chaque utilisateur n'accède qu'à ses propres migraines.
 */
class MigrainePolicy
{
    public function view(User $user, Migraine $migraine): bool
    {
        return $migraine->user_id === $user->id;
    }

    public function update(User $user, Migraine $migraine): bool
    {
        return $migraine->user_id === $user->id;
    }

    public function delete(User $user, Migraine $migraine): bool
    {
        return $migraine->user_id === $user->id;
    }
}
