<?php

namespace App\Services;

use App\Models\Migraine;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Règles du chronomètre (cf. CLAUDE.md) :
 * - une seule migraine active par utilisateur ;
 * - on stocke l'heure de début, jamais un compteur.
 *
 * Utilisé à la fois par les composants Livewire et par l'API Sanctum.
 */
class MigraineTimer
{
    /**
     * Démarre une migraine. Si une migraine est déjà en cours, on la renvoie
     * telle quelle (un double tap en pleine crise ne doit rien casser).
     */
    public function start(User $user, ?CarbonInterface $startedAt = null): Migraine
    {
        return DB::transaction(function () use ($user, $startedAt) {
            // Verrou sur la ligne user : deux requêtes simultanées ne peuvent pas créer deux chronos.
            User::whereKey($user->id)->lockForUpdate()->first();

            $active = $user->migraines()->active()->first();
            if ($active) {
                return $active;
            }

            $startedAt ??= now();
            if ($startedAt->isFuture()) {
                throw ValidationException::withMessages(['started_at' => 'Le début ne peut pas être dans le futur.']);
            }

            return $user->migraines()->create(['started_at' => $startedAt->utc()]);
        });
    }

    /** Arrête le chrono : renseigne ended_at (la durée est calculée par le modèle). */
    public function stop(Migraine $migraine, ?CarbonInterface $endedAt = null): Migraine
    {
        if (! $migraine->isActive()) {
            return $migraine;
        }

        $endedAt ??= now();
        if ($endedAt->lt($migraine->started_at)) {
            throw ValidationException::withMessages(['ended_at' => 'La fin doit être après le début.']);
        }

        $migraine->update(['ended_at' => $endedAt->utc()]);

        return $migraine;
    }

    /** Annule un démarrage par erreur (supprime la migraine en cours). */
    public function cancel(Migraine $migraine): void
    {
        if ($migraine->isActive()) {
            $migraine->delete();
        }
    }
}
