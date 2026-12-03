<?php

use App\Livewire\Calendar;
use App\Livewire\Chrono;
use App\Models\Migraine;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create(['timezone' => 'Europe/Paris']);
    $this->actingAs($this->user);
});

it('starts, stops and saves optional details in a few taps', function () {
    $component = Livewire::test(Chrono::class)
        ->assertSee('Démarrer')
        ->call('start')
        ->assertSee('Arrêter');

    $migraine = $this->user->migraines()->active()->sole();

    $this->travel(2)->hours();

    $component->call('stop')
        ->assertSet('finishedId', $migraine->id)
        ->assertSee('Quelques détails ?')
        ->set('form.intensity', 6)
        ->set('form.symptoms', ['aura', 'photophobia'])
        ->set('form.medication', 'Ibuprofène 400 mg')
        ->call('saveDetails')
        ->assertHasNoErrors()
        ->assertSet('finishedId', null);

    $migraine->refresh();
    expect($migraine->isActive())->toBeFalse()
        ->and($migraine->duration_seconds)->toBeGreaterThanOrEqual(7200)
        ->and($migraine->intensity)->toBe(6)
        ->and($migraine->symptoms)->toBe(['aura', 'photophobia']);
});

it('asks the intensity in a pop-up right after stopping and saves it immediately', function () {
    $component = Livewire::test(Chrono::class)->call('start')->call('stop')
        ->assertSet('askIntensity', true)
        ->assertSee('Quelle était l’intensité ?')
        ->assertSee('Sévère')
        ->call('pickIntensity', 8)
        ->assertSet('askIntensity', false)
        ->assertSet('form.intensity', 8)
        ->assertDontSee('Quelle était l’intensité ?');

    expect($this->user->migraines()->sole()->intensity)->toBe(8);

    // « Plus tard » ferme la pop-up sans rien enregistrer
    Livewire::test(Chrono::class)->call('start')->call('stop')->call('skipIntensity')->assertSet('askIntensity', false);
    expect($this->user->migraines()->latest('id')->first()->intensity)->toBeNull();
});

it('rejects an out-of-range intensity from the pop-up', function () {
    Livewire::test(Chrono::class)->call('start')->call('stop')->call('pickIntensity', 42);
    expect($this->user->migraines()->sole()->intensity)->toBeNull();
});

it('lets the details be skipped', function () {
    Livewire::test(Chrono::class)->call('start')->call('stop')->call('skipDetails')->assertSet('finishedId', null);

    expect($this->user->migraines()->sole()->intensity)->toBeNull();
});

it('rejects invalid details', function () {
    Livewire::test(Chrono::class)->call('start')->call('stop')
        ->set('form.intensity', 11)
        ->set('form.side', 'top')
        ->call('saveDetails')
        ->assertHasErrors(['form.intensity', 'form.side']);
});

it('cancels a start made by mistake, after a confirmation pop-up', function () {
    Livewire::test(Chrono::class)->call('start')
        ->set('confirmingCancel', true)
        ->assertSee('Annuler cette migraine ?')
        ->call('cancel')
        ->assertSet('confirmingCancel', false);

    expect($this->user->migraines()->count())->toBe(0);
});

it('adds, edits and deletes a migraine from the calendar', function () {
    $component = Livewire::test(Calendar::class)
        ->call('selectDay', '2026-11-20')
        ->call('create')
        ->set('form.started_at', '2026-11-20T08:00')
        ->set('form.ended_at', '2026-11-20T11:15')
        ->set('form.intensity', 4)
        ->call('save')
        ->assertHasNoErrors();

    $migraine = $this->user->migraines()->sole();
    expect($migraine->started_at->toDateTimeString())->toBe('2026-11-20 07:00:00') // stocké en UTC
        ->and($migraine->duration_seconds)->toBe(3 * 3600 + 15 * 60);

    $component->call('edit', $migraine->id)
        ->assertSet('form.started_at', '2026-11-20T08:00')
        ->set('form.ended_at', '2026-11-20T07:00')
        ->call('save')
        ->assertHasErrors('form.ended_at');

    // Suppression : pop-up de confirmation, rien n'est supprimé avant de confirmer
    $component->call('confirmDelete', $migraine->id)
        ->assertSet('deletingId', $migraine->id)
        ->assertSee('Supprimer cette migraine ?')
        ->call('cancelDelete')
        ->assertSet('deletingId', null);
    expect($this->user->migraines()->count())->toBe(1);

    $component->call('confirmDelete', $migraine->id)->call('delete')->assertSet('deletingId', null);
    expect($this->user->migraines()->count())->toBe(0);
});

it('cannot touch another user\'s migraine from the calendar', function () {
    $other = Migraine::factory()->for(User::factory())->create();

    Livewire::test(Calendar::class)->call('edit', $other->id)->assertForbidden();
    Livewire::test(Calendar::class)->call('confirmDelete', $other->id)->assertForbidden();
    Livewire::test(Calendar::class)->set('deletingId', $other->id)->call('delete')->assertForbidden();
    expect(Migraine::find($other->id))->not->toBeNull();
});

it('records which side of the head was affected', function () {
    Livewire::test(Chrono::class)->call('start')->call('stop')
        ->assertSee('Côté touché')
        ->assertDontSee('Déclencheurs')
        ->set('form.side', 'right')
        ->call('saveDetails')
        ->assertHasNoErrors();

    expect($this->user->migraines()->sole()->side)->toBe('right');
});
