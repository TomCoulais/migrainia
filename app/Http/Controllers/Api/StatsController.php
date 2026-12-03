<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MigraineStats;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StatsController extends Controller
{
    /** GET /api/stats?from=&to= (par défaut : les 3 derniers mois). */
    public function __invoke(Request $request, MigraineStats $stats): JsonResponse
    {
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $tz = $request->user()->displayTimezone();
        $to = $request->filled('to') ? CarbonImmutable::parse($request->string('to'), $tz) : CarbonImmutable::now($tz);
        $from = $request->filled('from') ? CarbonImmutable::parse($request->string('from'), $tz) : $to->subMonthsNoOverflow(3)->addDay();

        return response()->json(['data' => $stats->summary($request->user(), $from, $to)]);
    }
}
