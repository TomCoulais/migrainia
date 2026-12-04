<?php

use App\Models\Migraine;
use App\Models\User;

it('redirects guests to the login page', function (string $uri) {
    $this->get($uri)->assertRedirect('/login');
})->with(['/chrono', '/calendrier', '/statistiques', '/settings/data', '/export/pdf']);

it('shows the welcome page to guests and sends members to the chrono', function () {
    $this->get('/')->assertOk()->assertSee('Créer un compte');

    $this->actingAs(User::factory()->create())->get('/')->assertRedirect('/chrono');
});

it('renders every screen with data, in French', function (string $uri, string $text) {
    $user = User::factory()->create();
    Migraine::factory()->count(5)->for($user)->create();
    Migraine::factory()->active()->for($user)->create();

    $this->actingAs($user)->get($uri)->assertOk()->assertSee($text);
})->with([
    ['/chrono', 'Chronomètre'],
    ['/calendrier', 'Calendrier'],
    ['/statistiques', 'Rapport PDF pour le médecin'],
    ['/settings/profile', 'Fuseau horaire'],
    ['/settings/password', 'Mot de passe'],
    ['/settings/appearance', 'Sombre'],
    ['/settings/data', 'Télécharger mes données'],
]);

it('downloads the doctor report as a PDF', function () {
    $user = User::factory()->create();
    Migraine::factory()->count(3)->for($user)->create(['started_at' => now()->subDays(2), 'ended_at' => now()->subDays(2)->addHours(3)]);

    $response = $this->actingAs($user)->get('/export/pdf');

    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF');
});

it('exports all personal data as JSON (GDPR)', function () {
    $user = User::factory()->create();
    Migraine::factory()->count(2)->for($user)->create();
    Migraine::factory()->for(User::factory())->create(); // donnée d'un autre utilisateur

    $this->actingAs($user)->get('/export/donnees')
        ->assertOk()
        ->assertJsonPath('account.email', $user->email)
        ->assertJsonCount(2, 'migraines');
});

it('sends the exports as real downloads the Android app can save', function (string $uri, string $type, string $extension) {
    $user = User::factory()->create();
    Migraine::factory()->for($user)->create(['started_at' => now()->subDays(2), 'ended_at' => now()->subDays(2)->addHours(3)]);

    // Requête faite par le gestionnaire de téléchargements du téléphone, avec le cookie de la page.
    $response = $this->actingAs($user)->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 16) MigrainiaApp/1')->get($uri);

    $response->assertOk();
    expect($response->headers->get('content-type'))->toStartWith($type)
        // Format lu par URLUtil.guessFileName (nom du fichier enregistré dans Téléchargements).
        ->and($response->headers->get('content-disposition'))->toMatch('/^attachment;\s*filename="?migrainia-[\w-]+\.'.$extension.'"?$/');
})->with([
    ['/export/pdf', 'application/pdf', 'pdf'],
    ['/export/donnees', 'application/json', 'json'],
]);
