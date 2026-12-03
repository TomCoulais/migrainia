<?php

use App\Models\Migraine;
use App\Models\User;
use App\Services\MigraineCalendar;

it('shows a migraine spanning midnight on both days, in the user timezone', function () {
    $user = User::factory()->create(['timezone' => 'Europe/Paris']);
    Migraine::factory()->for($user)->create([
        'started_at' => '2026-12-04 21:30:00', // 22:30 à Paris
        'ended_at' => '2026-12-05 05:00:00',   // 06:00 à Paris
        'intensity' => 9,
    ]);

    $days = app(MigraineCalendar::class)->month($user, 2026, 12);

    expect(array_keys($days))->toBe(['2026-12-04', '2026-12-05'])
        ->and($days['2026-12-04']['level'])->toBe('severe');
});

it('uses the local day, not the UTC day', function () {
    $user = User::factory()->create(['timezone' => 'Europe/Paris']);
    // 23:30 UTC le 9 = 00:30 le 10 à Paris
    Migraine::factory()->for($user)->create([
        'started_at' => '2026-12-09 23:30:00',
        'ended_at' => '2026-12-10 01:00:00',
        'intensity' => null,
    ]);

    $days = app(MigraineCalendar::class)->month($user, 2026, 12);

    expect(array_keys($days))->toBe(['2026-12-10'])
        ->and($days['2026-12-10']['level'])->toBe('none');
});

it('does not overflow on the next day when ending exactly at midnight', function () {
    $user = User::factory()->create(['timezone' => 'UTC']);
    Migraine::factory()->for($user)->create([
        'started_at' => '2026-12-12 20:00:00',
        'ended_at' => '2026-12-13 00:00:00',
    ]);

    expect(array_keys(app(MigraineCalendar::class)->month($user, 2026, 12)))->toBe(['2026-12-12']);
});

it('counts migraine days per month for the year view', function () {
    $user = User::factory()->create(['timezone' => 'UTC']);
    Migraine::factory()->for($user)->create(['started_at' => '2026-03-01 10:00', 'ended_at' => '2026-03-02 10:00']);
    Migraine::factory()->for($user)->create(['started_at' => '2026-03-01 18:00', 'ended_at' => '2026-03-01 20:00']);

    $year = app(MigraineCalendar::class)->year($user, 2026);

    expect($year[3])->toBe(2)->and($year[4])->toBe(0);
});

it('computes the duration whenever the end changes', function () {
    $migraine = Migraine::factory()->create(['started_at' => '2026-12-01 10:00', 'ended_at' => '2026-12-01 11:30']);
    expect($migraine->duration_seconds)->toBe(5400);

    $migraine->update(['ended_at' => '2026-12-01 12:00']);
    expect($migraine->fresh()->duration_seconds)->toBe(7200);
});
