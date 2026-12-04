<?php

use App\Models\Migraine;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user);
});

function offlineMigraine(array $overrides = []): array
{
    return [
        'uuid' => (string) Str::uuid(),
        'started_at' => now()->subHours(5)->toIso8601ZuluString(),
        'ended_at' => now()->subHours(2)->toIso8601ZuluString(),
        'intensity' => 6,
        'symptoms' => ['nausea'],
        'side' => 'left',
        'medication' => 'Ibuprofène',
        'notes' => 'Au bureau',
        ...$overrides,
    ];
}

it('creates migraines recorded offline', function () {
    $a = offlineMigraine();
    $b = offlineMigraine(['intensity' => null, 'symptoms' => [], 'notes' => '']);

    $this->postJson('/api/sync', ['migraines' => [$a, $b]])
        ->assertOk()
        ->assertJsonPath('results.0.status', 'created')
        ->assertJsonPath('results.1.status', 'created');

    $saved = $this->user->migraines()->where('client_uuid', $a['uuid'])->sole();
    expect($saved->duration_seconds)->toBe(3 * 3600)
        ->and($saved->symptoms)->toBe(['nausea'])
        ->and($saved->side)->toBe('left')
        ->and($this->user->migraines()->where('client_uuid', $b['uuid'])->sole()->notes)->toBeNull();
});

it('never creates duplicates when the same rows are sent again', function () {
    $item = offlineMigraine();

    $this->postJson('/api/sync', ['migraines' => [$item]])->assertJsonPath('results.0.status', 'created');
    $this->postJson('/api/sync', ['migraines' => [$item]])->assertJsonPath('results.0.status', 'updated');
    $this->postJson('/api/sync', ['migraines' => [[...$item, 'intensity' => 9]]])->assertJsonPath('results.0.status', 'updated');

    expect($this->user->migraines()->count())->toBe(1)
        ->and($this->user->migraines()->sole()->intensity)->toBe(9);
});

it('syncs a running migraine, then its end', function () {
    $item = offlineMigraine(['ended_at' => null]);

    $this->postJson('/api/sync', ['migraines' => [$item]])->assertJsonPath('results.0.status', 'created');
    expect($this->user->migraines()->active()->count())->toBe(1);

    $this->postJson('/api/sync', ['migraines' => [[...$item, 'ended_at' => now()->toIso8601ZuluString()]]])
        ->assertJsonPath('results.0.status', 'updated');
    expect($this->user->migraines()->active()->count())->toBe(0);
});

it('refuses a second running migraine but keeps the others', function () {
    Migraine::factory()->active()->for($this->user)->create();

    $this->postJson('/api/sync', ['migraines' => [offlineMigraine(['ended_at' => null]), offlineMigraine()]])
        ->assertOk()
        ->assertJsonPath('results.0.status', 'conflict')
        ->assertJsonPath('results.1.status', 'created');
});

it('reports invalid rows individually', function () {
    $this->postJson('/api/sync', ['migraines' => [
        offlineMigraine(['intensity' => 42]),
        offlineMigraine(['uuid' => 'pas-un-uuid']),
        offlineMigraine(['started_at' => now()->addDay()->toIso8601ZuluString(), 'ended_at' => null]),
        offlineMigraine(),
    ]])
        ->assertOk()
        ->assertJsonPath('results.0.status', 'invalid')
        ->assertJsonPath('results.1.status', 'invalid')
        ->assertJsonPath('results.2.status', 'invalid')
        ->assertJsonPath('results.3.status', 'created');
});

it('deletes a migraine cancelled on the phone', function () {
    $item = offlineMigraine(['ended_at' => null]);
    $this->postJson('/api/sync', ['migraines' => [$item]]);

    $this->postJson('/api/sync', ['migraines' => [['uuid' => $item['uuid'], 'deleted' => true]]])
        ->assertJsonPath('results.0.status', 'deleted');

    expect($this->user->migraines()->count())->toBe(0);
});

it('only touches the current user\'s rows', function () {
    $other = User::factory()->create();
    $uuid = (string) Str::uuid();
    Migraine::factory()->for($other)->create(['client_uuid' => $uuid, 'intensity' => 2]);

    $this->postJson('/api/sync', ['migraines' => [offlineMigraine(['uuid' => $uuid, 'intensity' => 8])]])
        ->assertJsonPath('results.0.status', 'created');

    expect(Migraine::where('user_id', $other->id)->sole()->intensity)->toBe(2);
});

it('exposes the option lists', function () {
    $this->getJson('/api/options')
        ->assertOk()
        ->assertJsonPath('symptoms.nausea', 'Nausée')
        ->assertJsonPath('sides.right', 'Côté droit');
});

it('opens a web session from the app with a one-minute signed link', function () {
    $url = $this->postJson('/api/app/web-session', ['to' => 'stats'])->assertOk()->json('url');

    auth()->forgetGuards();
    $this->get($url)->assertRedirect(route('stats'));
    $this->assertAuthenticatedAs($this->user, 'web');
});

it('carries the theme chosen in the app chrono over to the server pages', function () {
    $url = $this->postJson('/api/app/web-session', ['to' => 'calendar', 'theme' => 'dark'])->assertOk()->json('url');
    $this->postJson('/api/app/web-session', ['theme' => 'pink'])->assertUnprocessable();

    auth()->forgetGuards();
    $this->get($url)->assertRedirect(route('calendar', ['theme' => 'dark']));

    // et l'onglet Chrono des pages serveur renvoie le thème au chrono de l'app
    $this->withHeader('User-Agent', 'Mozilla/5.0 MigrainiaApp/1')->get(route('calendar'))
        ->assertSee("?theme=' + (\$flux.appearance || 'system')", false);
});

it('rejects a tampered or expired session link', function () {
    $url = $this->postJson('/api/app/web-session')->json('url');
    auth()->forgetGuards();

    $other = User::factory()->create();
    $this->get(str_replace("/session/{$this->user->id}", "/session/{$other->id}", $url))->assertForbidden();

    $this->travel(2)->minutes();
    $this->get($url)->assertForbidden();
});

it('sends the app chrono tab to the offline chrono', function () {
    $this->actingAs($this->user)
        ->withHeaders(['User-Agent' => 'Mozilla/5.0 Android MigrainiaApp/1'])
        ->get('/calendrier')
        ->assertSee('href="https://localhost/"', false);
});

it('keeps the side when an older app version does not send it', function () {
    $m = offlineMigraine();
    $this->postJson('/api/sync', ['migraines' => [$m]])->assertOk();

    $old = $m;
    unset($old['side']);
    $this->postJson('/api/sync', ['migraines' => [[...$old, 'intensity' => 8]]])
        ->assertJsonPath('results.0.status', 'updated');

    expect($this->user->migraines()->sole())->side->toBe('left')->intensity->toBe(8);
});

it('rejects an unknown side', function () {
    $this->postJson('/api/sync', ['migraines' => [offlineMigraine(['side' => 'top'])]])
        ->assertJsonPath('results.0.status', 'invalid');
});
