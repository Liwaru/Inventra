<?php

namespace App\Providers;

use App\Models\User;
use App\Services\AccessMatrix;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(AccessMatrix::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('view-role-dashboard', fn (User $user, string $role) => $user->role?->value === $role);
        Gate::define('use-workspace', fn (User $user) => $user->role !== null);
        foreach (array_keys(AccessMatrix::RULES) as $ability) {
            Gate::define($ability, fn (User $user) => app(AccessMatrix::class)->allows($user, $ability));
        }
    }
}
