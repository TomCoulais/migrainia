<?php

use App\Models\Migraine;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('counts each medication of a combined treatment in the statistics', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);
    $migraine = fn (string $medication, int $daysAgo) => Migraine::factory()->for($user)->create([
        'started_at' => now()->subDays($daysAgo), 'ended_at' => now()->subDays($daysAgo)->addHours(2), 'medication' => $medication,
    ]);

    $migraine('Almotriptan', 20);
    $migraine('Almotriptan + kétoprofène', 1);
    $migraine('almotriptan 12,5 mg à 14 h, Ketoprofene 100 mg', 5);

    $this->getJson('/api/stats')->assertOk()
        ->assertJsonPath('data.top_medications', [
            ['label' => 'Almotriptan', 'count' => 3],
            ['label' => 'Kétoprofène', 'count' => 2],
        ]);
});
