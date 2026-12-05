<?php

use App\Livewire\Calendar;
use App\Models\Migraine;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

/*
 * Actualisation automatique entre appareils : empreinte des migraines (web + app)
 * et téléchargement des changements par l'app Android.
 */

beforeEach(function () {
    $this->user = User::factory()->create();
});

it('changes the version when a migraine is added, edited or deleted', function () {
    Sanctum::actingAs($this->user);
    $version = fn () => $this->getJson('/api/sync/version')->assertOk()->json('version');

    $v1 = $version();
    $migraine = Migraine::factory()->for($this->user)->create();
    $v2 = $version();
    $this->travel(2)->seconds();
    $migraine->update(['intensity' => 3]);
    $v3 = $version();
    $migraine->delete();
    $v4 = $version();

    expect([$v1, $v2, $v3, $v4])->toHaveCount(4)->and(array_unique([$v1, $v2, $v3, $v4]))->toHaveCount(4);
    expect($version())->toBe($v4);
});

it('exposes the version to the web pages of the logged-in user only', function () {
    $this->get('/migraines/version')->assertRedirect('/login');

    $this->actingAs($this->user)->getJson('/migraines/version')->assertOk()->assertJsonStructure(['version']);
});

it('gives every migraine an identifier the phone can use, even when created on the web', function () {
    $migraine = Migraine::factory()->for($this->user)->create(['client_uuid' => null]);

    expect(Str::isUuid($migraine->client_uuid))->toBeTrue();
});

it('sends the phone recent migraines, then only what changed', function () {
    Sanctum::actingAs($this->user);
    $recent = Migraine::factory()->for($this->user)->create(['started_at' => now()->subDays(2), 'ended_at' => now()->subDays(2)->addHour(), 'side' => 'left']);
    Migraine::factory()->for($this->user)->create(['started_at' => now()->subDays(120), 'ended_at' => now()->subDays(120)->addHour()]);
    Migraine::factory()->for(User::factory())->create(['started_at' => now()->subDay(), 'ended_at' => now()->subDay()->addHour()]);
    $this->travel(5)->seconds();

    $first = $this->getJson('/api/sync/changes')->assertOk()
        ->assertJsonCount(1, 'migraines')
        ->assertJsonPath('migraines.0.uuid', $recent->client_uuid)
        ->assertJsonPath('migraines.0.side', 'left')
        ->json();

    $this->travel(5)->seconds();
    $added = Migraine::factory()->for($this->user)->active()->create();
    $recent->delete();

    $this->getJson('/api/sync/changes?since='.urlencode($first['cursor']))->assertOk()
        ->assertJsonCount(1, 'migraines')
        ->assertJsonPath('migraines.0.uuid', $added->client_uuid)
        ->assertJsonPath('migraines.0.ended_at', null)
        ->assertJsonPath('deleted', [$recent->client_uuid]);
});

it('does not bring back a migraine deleted on the PC when the phone sends an old copy', function () {
    Sanctum::actingAs($this->user);
    $migraine = Migraine::factory()->for($this->user)->create(['started_at' => now()->subHours(5), 'ended_at' => now()->subHours(4)]);
    $uuid = $migraine->client_uuid;
    $migraine->delete();

    $this->postJson('/api/sync', ['migraines' => [[
        'uuid' => $uuid,
        'started_at' => now()->subHours(5)->toIso8601ZuluString(),
        'ended_at' => now()->subHours(4)->toIso8601ZuluString(),
        'intensity' => 9,
    ]]])->assertJsonPath('results.0.status', 'deleted');

    expect($this->user->migraines()->count())->toBe(0);
});

it('re-renders the calendar when another device changed a migraine', function () {
    $this->actingAs($this->user);
    $component = Livewire::test(Calendar::class)->assertSee('Aucune migraine enregistrée');

    // « Aujourd'hui » au sens du calendrier : le jour de l'utilisateur (Paris), pas le jour UTC.
    $today = now($this->user->displayTimezone())->startOfDay();
    Migraine::factory()->for($this->user)->create(['started_at' => $today->copy()->addHours(9)->utc(), 'ended_at' => $today->copy()->addHours(10)->utc(), 'intensity' => 6]);

    $component->dispatch('migraines-changed')->assertDontSee('Aucune migraine enregistrée')->assertSee('6/10');
});
