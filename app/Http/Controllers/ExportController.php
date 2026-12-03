<?php

namespace App\Http\Controllers;

use App\Http\Resources\MigraineResource;
use App\Services\MigraineCalendar;
use App\Services\MigraineStats;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ExportController extends Controller
{
    /** Rapport PDF pour le médecin. GET /export/pdf?from=&to= (web) ou /api/export/pdf (API). */
    public function pdf(Request $request, MigraineStats $stats, MigraineCalendar $calendar): Response
    {
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $user = $request->user();
        $tz = $user->displayTimezone();
        $to = $request->filled('to') ? CarbonImmutable::parse($request->string('to'), $tz) : CarbonImmutable::now($tz);
        $from = $request->filled('from') ? CarbonImmutable::parse($request->string('from'), $tz) : $to->subMonthsNoOverflow(3)->addDay();

        $summary = $stats->summary($user, $from, $to);
        $migraines = $user->migraines()
            ->whereBetween('started_at', [$from->startOfDay()->utc(), $to->endOfDay()->utc()])
            ->orderBy('started_at')
            ->get();

        $pdf = Pdf::loadView('pdf.report', [
            'user' => $user,
            'tz' => $tz,
            'from' => $from,
            'to' => $to,
            'summary' => $summary,
            'migraines' => $migraines,
            'generatedAt' => CarbonImmutable::now($tz),
        ])->setPaper('a4');

        return $pdf->download(sprintf('migrainia-%s-%s.pdf', $from->toDateString(), $to->toDateString()));
    }

    /** Export RGPD : toutes les données de l'utilisateur en JSON. */
    public function data(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'exported_at' => now()->toIso8601ZuluString(),
            'account' => $user->only(['name', 'email', 'timezone', 'created_at']),
            'migraines' => MigraineResource::collection($user->migraines()->orderBy('started_at')->get())->resolve(),
        ], 200, [
            'Content-Disposition' => 'attachment; filename="migrainia-mes-donnees.json"',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }
}
