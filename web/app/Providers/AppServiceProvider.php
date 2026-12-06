<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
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
        $is = fn (User $u, Role ...$roles) => in_array($u->role, $roles, true);

        Gate::define('admin', fn (User $u) => $is($u, Role::Admin));
        Gate::define('view-people', fn (User $u) => $is($u, Role::Admin));
        Gate::define('view-all-totals', fn (User $u) => $is($u, Role::Accounting, Role::Admin));
        Gate::define('view-assigned-totals', fn (User $u) => $is($u, Role::Project, Role::Accounting, Role::Admin));
    }
}
