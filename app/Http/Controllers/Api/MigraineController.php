<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StopMigraineRequest;
use App\Http\Requests\StoreMigraineRequest;
use App\Http\Requests\UpdateMigraineRequest;
use App\Http\Resources\MigraineResource;
use App\Models\Migraine;
use App\Services\MigraineCalendar;
use App\Services\MigraineTimer;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class MigraineController extends Controller
{
    public function __construct(private MigraineTimer $timer) {}

    /** GET /api/migraines?from=YYYY-MM-DD&to=YYYY-MM-DD (dates dans le fuseau de l'utilisateur). */
    public function index(Request $request, MigraineCalendar $calendar): AnonymousResourceCollection
    {
        $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $tz = $request->user()->displayTimezone();
        $from = CarbonImmutable::parse($request->string('from'), $tz)->startOfDay();
        $to = CarbonImmutable::parse($request->string('to'), $tz)->endOfDay();

        abort_if($from->diffInDays($to) > 400, 422, 'Période trop longue (400 jours maximum).');

        return MigraineResource::collection($calendar->between($request->user(), $from, $to));
    }

    /** GET /api/migraines/active */
    public function active(Request $request): JsonResponse
    {
        $migraine = $request->user()->migraines()->active()->first();

        return response()->json([
            'data' => $migraine ? new MigraineResource($migraine) : null,
            'server_time' => now()->toIso8601ZuluString(),
        ]);
    }

    /**
     * POST /api/migraines/start
     * started_at optionnel : permet de synchroniser un démarrage fait hors-ligne.
     */
    public function start(Request $request): JsonResponse
    {
        $request->validate(['started_at' => ['nullable', 'date', 'before_or_equal:now']]);

        $migraine = $this->timer->start($request->user(), $request->date('started_at')?->utc());

        return (new MigraineResource($migraine))
            ->response()
            ->setStatusCode($migraine->wasRecentlyCreated ? 201 : 200);
    }

    /** POST /api/migraines/{migraine}/stop */
    public function stop(StopMigraineRequest $request, Migraine $migraine): MigraineResource
    {
        $this->timer->stop($migraine, $request->date('ended_at')?->utc());
        $migraine->update($request->safe()->except('ended_at'));

        return new MigraineResource($migraine);
    }

    /** POST /api/migraines : ajout manuel d'une migraine oubliée. */
    public function store(StoreMigraineRequest $request): JsonResponse
    {
        $migraine = $request->user()->migraines()->create([
            ...$request->validated(),
            'started_at' => $request->date('started_at')->utc(),
            'ended_at' => $request->date('ended_at')->utc(),
        ]);

        return (new MigraineResource($migraine))->response()->setStatusCode(201);
    }

    public function show(Migraine $migraine): MigraineResource
    {
        Gate::authorize('view', $migraine);

        return new MigraineResource($migraine);
    }

    public function update(UpdateMigraineRequest $request, Migraine $migraine): MigraineResource
    {
        $data = $request->validated();
        foreach (['started_at', 'ended_at'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = $request->date($field)?->utc();
            }
        }

        $migraine->update($data);

        return new MigraineResource($migraine);
    }

    public function destroy(Migraine $migraine): Response
    {
        Gate::authorize('delete', $migraine);
        $migraine->delete();

        return response()->noContent();
    }
}
