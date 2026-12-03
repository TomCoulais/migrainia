<?php

namespace App\Providers;

use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        /*
         * L'app Android ajoute "MigrainiaApp" à son User-Agent.
         * Dans ce cas, l'onglet Chrono renvoie vers le chrono hors-ligne embarqué dans l'app.
         */
        Request::macro('fromMigrainiaApp', function (): bool {
            /** @var Request $this */
            return str_contains((string) $this->userAgent(), 'MigrainiaApp');
        });
    }
}
