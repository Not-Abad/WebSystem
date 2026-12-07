<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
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
        // Paginación con el estilo visual propio del proyecto.
        Paginator::defaultView('vendor.pagination.proyecto');
        Paginator::defaultSimpleView('vendor.pagination.proyecto-simple');
    }
}
