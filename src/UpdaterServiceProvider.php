<?php

namespace Yveskhalil556\Updater;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Yveskhalil556\Updater\Console\BuildCommand;
use Yveskhalil556\Updater\Console\CheckCommand;
use Yveskhalil556\Updater\Console\RollbackCommand;
use Yveskhalil556\Updater\Console\RunCommand;
use Yveskhalil556\Updater\Http\Middleware\AuthorizeUpdater;
use Yveskhalil556\Updater\Http\Middleware\VerifyRunToken;
use Yveskhalil556\Updater\Support\UpdateRunner;
use Yveskhalil556\Updater\Support\UpdateState;
use Yveskhalil556\Updater\Support\VersionManager;

class UpdaterServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/updater.php', 'updater');

        $this->app->singleton(VersionManager::class);
        $this->app->singleton(UpdateState::class);
        $this->app->singleton(UpdateRunner::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'updater');

        // The maintenance-mode bypass cookie is read before the cookie
        // middleware runs, so it must not be encrypted when we set it.
        if (method_exists(\Illuminate\Cookie\Middleware\EncryptCookies::class, 'except')) {
            \Illuminate\Cookie\Middleware\EncryptCookies::except('laravel_maintenance');
        }
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/components', 'updater');

        // Default rule: local environment, or a user listed in allowed_emails.
        // Apps override it with their own Gate::define('manage-updates', ...).
        if (! Gate::has('manage-updates')) {
            Gate::define('manage-updates', function (?Authenticatable $user = null) {
                if (app()->environment('local')) {
                    return true;
                }

                return $user !== null
                    && in_array($user->email ?? null, (array) config('updater.allowed_emails', []), true);
            });
        }

        $prefix = trim(config('updater.path', 'admin/update'), '/');

        Route::middleware(array_merge((array) config('updater.middleware', ['web', 'auth']), [AuthorizeUpdater::class]))
            ->prefix($prefix)
            ->name('updater.')
            ->group(__DIR__.'/../routes/web.php');

        Route::middleware([VerifyRunToken::class])
            ->prefix($prefix)
            ->name('updater.')
            ->group(__DIR__.'/../routes/run.php');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/updater.php' => config_path('updater.php'),
            ], 'updater-config');

            $this->publishes([
                __DIR__.'/../resources/views' => resource_path('views/vendor/updater'),
            ], 'updater-views');

            $this->commands([CheckCommand::class, RunCommand::class, RollbackCommand::class, BuildCommand::class]);
        }
    }
}
