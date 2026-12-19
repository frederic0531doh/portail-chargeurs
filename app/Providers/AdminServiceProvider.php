<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Admin\AdminModule;
use App\View\Composers\Admin\ShellComposer;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/** Administration : accès aux modules (`admin.<module>`) et données communes des pages. */
class AdminServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        foreach (AdminModule::cases() as $module) {
            Gate::define($module->ability(), fn (User $user) => $module->allows($user));
        }

        View::composer('layouts.admin', ShellComposer::class);
    }
}
