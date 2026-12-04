<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MigraineRules;
use App\Models\Migraine;
use App\Services\MigraineChanges;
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

    /** GET /api/sync/version : empreinte des migraines (appelée toutes les 5 s par l'app). */
    public function version(Request $request, MigraineChanges $changes): JsonResponse
    {
        return response()->json(['version' => $changes->version($request->user())]);
    }

    /** GET /api/sync/changes?since= : migraines ajoutées / modifiées / supprimées ailleurs (PC…). */
    public function changes(Request $request, MigraineChanges $changes): JsonResponse
    {
        $request->validate(['since' => ['nullable', 'date']]);
        $since = $request->filled('since') ? CarbonImmutable::parse($request->input('since')) : null;

        return response()->json($changes->since($request->user(), $since));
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
        $request->validate([
            'to' => ['nullable', 'in:calendar,stats,settings.profile'],
            'theme' => ['nullable', 'in:light,dark,system'],
        ]);

        return response()->json([
            'url' => URL::temporarySignedRoute('app.session', now()->addMinute(), array_filter([
                'user' => $request->user()->id,
                'to' => $request->input('to', 'calendar'),
                // Thème choisi dans le chrono de l'app : appliqué aussi aux pages du serveur.
                'theme' => $request->input('theme'),
            ])),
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

        // Supprimée sur un autre appareil (PC…) pendant que le téléphone la modifiait : la suppression l'emporte.
        if (! $existing && DB::table('migraine_tombstones')->where('user_id', $user->id)->where('client_uuid', $uuid)->exists()) {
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
