<?php

namespace App\Providers;

// use Illuminate\Support\Facades\Gate;
use App\Models\User;
use App\Policies\UserPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        'App\Models\Berita' => 'App\Policies\BeritaPolicy',
        User::class => UserPolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        $this->registerPolicies();

        // Implicitly grant "Super Admin" role all permissions except UserPolicy checks,
        // which enforce self-protection, core 'admin' protection, kabupaten hierarchy, and permanent delete rules.
        Gate::before(function ($user, $ability, array $arguments = []) {
            $target = $arguments[0] ?? null;
            if ($target === User::class || $target instanceof User) {
                return null;
            }

            return $user->hasRole('Super Admin') ? true : null;
        });
    }
}
