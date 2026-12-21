<?php

namespace App\Providers;

use Illuminate\Support\Facades\Schema;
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
        // Required for MySQL 5.5 InnoDB 767-byte max index key length with utf8mb4 (191 * 4 = 764 bytes)
        Schema::defaultStringLength(191);
    }
}
