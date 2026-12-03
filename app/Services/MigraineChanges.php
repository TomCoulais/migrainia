<?php

namespace App\Services;

use App\Models\Migraine;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Ce qui a changé dans les migraines d'un utilisateur, pour actualiser
 * les autres appareils sans recharger la page (web) ni attendre (app Android).
 */
class MigraineChanges
{
    /** Au premier téléchargement, le téléphone ne reçoit que les migraines récentes. */
    public const INITIAL_DAYS = 60;

    /**
     * Empreinte des migraines : elle change dès qu'une migraine est ajoutée, modifiée ou supprimée.
     * Calculée à la volée (pas d'état à maintenir), une seule petite requête.
     */
    public function version(User $user): string
    {
        $m = $user->migraines()->toBase()
            ->selectRaw('count(*) as total, max(updated_at) as last_update, max(id) as last_id')
            ->first();
        $lastDeletion = DB::table('migraine_tombstones')->where('user_id', $user->id)->max('id');

        return sha1(implode('|', [$m->total, $m->last_update, $m->last_id, $lastDeletion]));
    }

    /**
     * Migraines modifiées et supprimées depuis $since (null = premier téléchargement).
     *
     * @return array{migraines: list<array<string, mixed>>, deleted: list<string>, cursor: string, version: string}
     */
    public function since(User $user, ?CarbonImmutable $since): array
    {
        // Curseur pris AVANT la lecture : une modification faite pendant la requête sera renvoyée la fois suivante.
        $cursor = CarbonImmutable::now()->utc();

        $migraines = $user->migraines()
            ->when(
                $since,
                fn ($q) => $q->where('updated_at', '>=', $since->utc()),
                fn ($q) => $q->where(fn ($q) => $q
                    ->whereNull('ended_at')
                    ->orWhere('ended_at', '>=', $cursor->subDays(self::INITIAL_DAYS))),
            )
            ->orderBy('started_at')
            ->get();

        $deleted = $since
            ? DB::table('migraine_tombstones')->where('user_id', $user->id)
                ->where('deleted_at', '>=', $since->utc())->pluck('client_uuid')->unique()->values()->all()
            : [];

        return [
            'migraines' => $migraines->map(fn (Migraine $m) => self::forDevice($m))->values()->all(),
            'deleted' => $deleted,
            'cursor' => $cursor->toIso8601ZuluString(),
            'version' => $this->version($user),
        ];
    }

    /** Format attendu par l'app Android (mêmes champs que son fichier CSV). */
    public static function forDevice(Migraine $m): array
    {
        return [
            'uuid' => $m->client_uuid,
            'started_at' => $m->started_at->toIso8601ZuluString(),
            'ended_at' => $m->ended_at?->toIso8601ZuluString(),
            'intensity' => $m->intensity,
            'symptoms' => $m->symptoms ?? [],
            'side' => $m->side,
            'medication' => $m->medication,
            'notes' => $m->notes,
            'updated_at' => $m->updated_at->toIso8601ZuluString(),
        ];
    }
}
