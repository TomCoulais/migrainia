<?php

use App\Http\Controllers\AppSessionController;
use App\Http\Controllers\ExportController;
use App\Livewire\Calendar;
use App\Livewire\Chrono;
use App\Livewire\Stats;
use App\Services\MigraineChanges;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::get('/', function () {
    return auth()->check() ? redirect()->route('chrono') : view('welcome');
})->name('home');

// Lien signé (1 min) : l'app mobile ouvre le calendrier/les stats sans redemander le mot de passe.
Route::get('app/session/{user}', AppSessionController::class)
    ->middleware(['signed', 'throttle:10,1'])
    ->name('app.session');

Route::middleware(['auth'])->group(function () {
    // Écrans principaux (composants Livewire = contrôleur + vue réactive)
    Route::get('chrono', Chrono::class)->name('chrono');
    Route::get('calendrier', Calendar::class)->name('calendar');
    Route::get('statistiques', Stats::class)->name('stats');

    // Empreinte des migraines : les pages ouvertes l'interrogent toutes les 5 s
    // et se mettent à jour seules quand une migraine change sur un autre appareil.
    Route::get('migraines/version', fn (MigraineChanges $changes) => response()->json([
        'version' => $changes->version(auth()->user()),
    ]))->name('migraines.version');

    // Exports
    Route::get('export/pdf', [ExportController::class, 'pdf'])->name('export.pdf');
    Route::get('export/donnees', [ExportController::class, 'data'])->name('export.data');

    // Réglages (composants Volt fournis par le starter kit)
    Route::redirect('settings', 'settings/profile');
    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
    Volt::route('settings/data', 'settings.data')->name('settings.data');
});

require __DIR__.'/auth.php';
