<?php

namespace App\Providers;

use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use App\Services\Hr\HrPermissions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use App\Services\TranslationService;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(TranslationService::class, function ($app) {
            return new TranslationService();
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Livewire::addPersistentMiddleware([
            SetLocale::class,
            ForcePasswordChange::class,
            \Spatie\Permission\Middleware\PermissionMiddleware::class,
        ]);

        Gate::before(function (User $user, string $ability): ?bool {
            if ($ability === 'hr.access.manage') {
                return $user->hasRole('super_admin');
            }

            return in_array($ability, HrPermissions::ALL, true) && $user->hasRole('super_admin') ? true : null;
        });

        // Load helper functions
        if (file_exists(app_path('helpers.php'))) {
            require_once app_path('helpers.php');
        }
        
        // Set locale from session - Laravel 11 compatible approach
        $this->app->afterResolving('request', function ($request) {
            if ($request->hasSession()) {
                $locale = $request->session()->get('locale', 'en');
                $supportedLocales = ['en', 'th'];
                if (in_array($locale, $supportedLocales)) {
                    $this->app->setLocale($locale);
                }
            }
        });
    }
}
