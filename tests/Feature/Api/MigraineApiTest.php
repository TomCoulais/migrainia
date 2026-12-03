<?php

use App\Models\Migraine;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->user = User::factory()->create(['timezone' => 'Europe/Paris']);
    Sanctum::actingAs($this->user);
});

it('issues a Sanctum token for a mobile device', function () {
    auth()->forgetGuards();
    $user = User::factory()->create(['password' => 'secret-password']);

    $this->postJson('/api/tokens', ['email' => $user->email, 'password' => 'secret-password', 'device_name' => 'Pixel'])
        ->assertCreated()
        ->assertJsonStructure(['token']);

    $this->postJson('/api/tokens', ['email' => $user->email, 'password' => 'wrong', 'device_name' => 'Pixel'])
        ->assertUnprocessable();
});

it('starts a single active migraine, even when tapped twice', function () {
    $first = $this->postJson('/api/migraines/start')->assertCreated()->json('data');
    $second = $this->postJson('/api/migraines/start')->assertOk()->json('data');

    expect($second['id'])->toBe($first['id'])
        ->and($this->user->migraines()->active()->count())->toBe(1);

    $this->getJson('/api/migraines/active')->assertJsonPath('data.id', $first['id']);
});

it('stops the chrono and computes the duration from the stored start', function () {
    $this->travelTo(now()->startOfMinute());
    $id = $this->postJson('/api/migraines/start')->json('data.id');

    $this->travel(95)->minutes();

    $this->postJson("/api/migraines/{$id}/stop", ['intensity' => 7, 'symptoms' => ['nausea']])
        ->assertOk()
        ->assertJsonPath('data.is_active', false)
        ->assertJsonPath('data.duration_seconds', 95 * 60)
        ->assertJsonPath('data.intensity', 7)
        ->assertJsonPath('data.intensity_level', 'strong');

    $this->getJson('/api/migraines/active')->assertJsonPath('data', null);
});

it('accepts an offline start time when syncing', function () {
    $startedAt = now()->subMinutes(20)->startOfSecond();

    $this->postJson('/api/migraines/start', ['started_at' => $startedAt->toIso8601String()])
        ->assertCreated()
        ->assertJsonPath('data.started_at', $startedAt->utc()->toIso8601ZuluString());
});

it('adds a forgotten migraine manually and validates it', function () {
    $this->postJson('/api/migraines', [
        'started_at' => '2026-11-02T09:00:00+01:00',
        'ended_at' => '2026-11-02T13:30:00+01:00',
        'intensity' => 5,
        'triggers' => ['stress', 'sleep'],
    ])->assertCreated()
        ->assertJsonPath('data.started_at', '2026-11-02T08:00:00Z')
        ->assertJsonPath('data.duration_seconds', 16200);

    $this->postJson('/api/migraines', [
        'started_at' => '2026-11-02T09:00:00+01:00',
        'ended_at' => '2026-11-02T08:00:00+01:00',
        'intensity' => 12,
        'triggers' => ['unknown'],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['ended_at', 'intensity', 'triggers.0']);
});

it('lists migraines of a period, including those spanning midnight', function () {
    Migraine::factory()->for($this->user)->create([
        'started_at' => '2026-11-30 21:00:00', // 22:00 à Paris
        'ended_at' => '2026-12-01 04:00:00',
    ]);
    Migraine::factory()->for($this->user)->create([
        'started_at' => '2026-10-10 10:00:00',
        'ended_at' => '2026-10-10 12:00:00',
    ]);

    $this->getJson('/api/migraines?from=2026-12-01&to=2026-12-31')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('updates and deletes a migraine', function () {
    $migraine = Migraine::factory()->for($this->user)->create();

    $this->patchJson("/api/migraines/{$migraine->id}", ['notes' => 'Après une nuit courte'])
        ->assertOk()
        ->assertJsonPath('data.notes', 'Après une nuit courte');

    $this->deleteJson("/api/migraines/{$migraine->id}")->assertNoContent();
    expect(Migraine::find($migraine->id))->toBeNull();
});

it('forbids access to another user\'s migraines', function () {
    $other = Migraine::factory()->for(User::factory())->create();

    $this->getJson("/api/migraines/{$other->id}")->assertForbidden();
    $this->patchJson("/api/migraines/{$other->id}", ['notes' => 'x'])->assertForbidden();
    $this->postJson("/api/migraines/{$other->id}/stop")->assertForbidden();
    $this->deleteJson("/api/migraines/{$other->id}")->assertForbidden();
});

it('returns statistics', function () {
    Migraine::factory()->for($this->user)->create([
        'started_at' => now()->subDays(3), 'ended_at' => now()->subDays(3)->addHours(2),
        'intensity' => 6, 'triggers' => ['stress'],
    ]);
    Migraine::factory()->for($this->user)->create([
        'started_at' => now()->subDays(10), 'ended_at' => now()->subDays(10)->addHours(4),
        'intensity' => 8, 'triggers' => ['stress', 'alcohol'],
    ]);

    $this->getJson('/api/stats')
        ->assertOk()
        ->assertJsonPath('data.count', 2)
        ->assertJsonPath('data.average_duration_seconds', 3 * 3600)
        ->assertJsonPath('data.average_intensity', 7)
        ->assertJsonPath('data.top_triggers.0.key', 'stress')
        ->assertJsonPath('data.top_triggers.0.count', 2);
});

it('requires a token', function () {
    auth()->forgetGuards();
    $this->app['auth']->guard('sanctum')->forgetUser();

    $this->withHeaders(['Accept' => 'application/json'])
        ->get('/api/migraines/active')
        ->assertUnauthorized();
})->skip(fn () => false);
