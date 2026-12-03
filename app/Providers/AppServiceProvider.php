<?php

namespace App\Providers;

use App\Models\Tiket;
use App\Policies\TicketPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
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
        date_default_timezone_set(config('app.timezone', 'Asia/Jakarta'));

        if (! app()->environment('testing') && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Gate::policy(Tiket::class, TicketPolicy::class);

        // Implicitly grant 'super_admin' and 'admin' roles all permissions
        Gate::before(function ($user, $ability) {
            return ($user && $user->hasRole(['super_admin', 'admin'])) ? true : null;
        });
    }
}
