<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MigraineRules;
use App\Models\Migraine;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;

/**
 * Synchronisation de l'app mobile hors-ligne.
 *
 * Le téléphone envoie les migraines de son fichier CSV ; chacune porte un "uuid"
 * généré sur le téléphone. On fait un upsert par (user_id, client_uuid), donc
 * renvoyer plusieurs fois la même ligne ne crée jamais de doublon.
 * Chaque ligne est traitée indépendamment : une ligne invalide n'empêche pas les autres.
 */
class SyncController extends Controller
{
    /** POST /api/sync */
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            'migraines' => ['present', 'array', 'max:500'],
            'migraines.*' => ['array'],
        ]);

        $user = $request->user();
        $results = [];

        foreach ($request->input('migraines') as $item) {
            $results[] = DB::transaction(fn () => $this->syncOne($user, $item));
        }

        return response()->json([
            'results' => $results,
            'server_time' => now()->toIso8601ZuluString(),
        ]);
    }

    /** GET /api/options : symptômes et côtés possibles (mis en cache par l'app). */
    public function options(): JsonResponse
    {
        return response()->json([
            'symptoms' => config('migrainia.symptoms'),
            'sides' => config('migrainia.sides'),
        ]);
    }

    /**
     * POST /api/app/web-session
     * Lien signé valable 1 minute qui ouvre une session web (calendrier, stats…)
     * dans l'app, sans redemander le mot de passe.
     */
    public function webSession(Request $request): JsonResponse
    {
        $request->validate(['to' => ['nullable', 'in:calendar,stats,settings.profile']]);

        return response()->json([
            'url' => URL::temporarySignedRoute('app.session', now()->addMinute(), [
                'user' => $request->user()->id,
                'to' => $request->input('to', 'calendar'),
            ]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{uuid: string|null, status: string, id?: int, errors?: array<string, list<string>>}
     */
    private function syncOne($user, array $item): array
    {
        $uuid = is_string($item['uuid'] ?? null) ? $item['uuid'] : null;

        $validator = Validator::make($item, [
            'uuid' => ['required', 'uuid'],
            'deleted' => ['sometimes', 'boolean'],
            'started_at' => ['required_unless:deleted,true', 'date'],
            'ended_at' => ['nullable', 'date', 'after:started_at'],
            ...MigraineRules::details(),
        ], [], MigraineRules::attributes());

        if ($validator->fails()) {
            return ['uuid' => $uuid, 'status' => 'invalid', 'errors' => $validator->errors()->toArray()];
        }

        $data = $validator->validated();
        $existing = $user->migraines()->where('client_uuid', $uuid)->lockForUpdate()->first();

        // Suppression faite sur le téléphone (ex. chrono annulé après une première synchro).
        if ($data['deleted'] ?? false) {
            $existing?->delete();

            return ['uuid' => $uuid, 'status' => 'deleted'];
        }

        $now = CarbonImmutable::now()->addMinutes(5); // tolérance d'horloge du téléphone
        $start = CarbonImmutable::parse($data['started_at'])->utc();
        $end = isset($data['ended_at']) ? CarbonImmutable::parse($data['ended_at'])->utc() : null;

        if ($start->gt($now) || $end?->gt($now)) {
            return ['uuid' => $uuid, 'status' => 'invalid', 'errors' => ['started_at' => ['Date dans le futur : vérifiez l’heure du téléphone.']]];
        }

        // Une seule migraine en cours par utilisateur.
        if ($end === null) {
            $otherActive = $user->migraines()->active()
                ->when($existing, fn ($q) => $q->whereKeyNot($existing->id))
                ->exists();
            if ($otherActive) {
                return ['uuid' => $uuid, 'status' => 'conflict', 'errors' => ['ended_at' => ['Une autre migraine est déjà en cours sur le serveur.']]];
            }
        }

        $attributes = [
            'started_at' => $start,
            'ended_at' => $end,
            'intensity' => $data['intensity'] ?? null,
            'symptoms' => array_values($data['symptoms'] ?? []) ?: null,
            'medication' => ($data['medication'] ?? null) ?: null,
            'notes' => ($data['notes'] ?? null) ?: null,
        ];
        // Une ancienne version de l'app n'envoie pas le côté : on ne l'efface pas.
        if (array_key_exists('side', $data)) {
            $attributes['side'] = $data['side'] ?: null;
        }

        if ($existing) {
            $existing->update($attributes);

            return ['uuid' => $uuid, 'status' => 'updated', 'id' => $existing->id];
        }

        $migraine = $user->migraines()->create(['client_uuid' => $uuid, ...$attributes]);

        return ['uuid' => $uuid, 'status' => 'created', 'id' => $migraine->id];
    }
}
