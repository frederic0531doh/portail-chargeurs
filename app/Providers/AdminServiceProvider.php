<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Admin\AdminModule;
use App\Support\Admin\UploadLimit;
use App\View\Composers\Admin\ShellComposer;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler) {
            if ($handler instanceof Handler) {
                $handler->renderable(fn (PostTooLargeException $e, Request $request) => $this->tooLargeUpload($request));
            }
        });
    }

    /**
     * Envoi plus gros que `post_max_size` : PHP n'a rien transmis, la session n'est pas ouverte. La page d'origine de
     * l'administration est rouverte avec ?envoi=trop-volumineux, qui affiche le message ; ailleurs, page 413 habituelle.
     */
    private function tooLargeUpload(Request $request): ?RedirectResponse
    {
        if (! $request->is('admin', 'admin/*') || $request->expectsJson() || ! UploadLimit::exceedsPostLimit($request)) {
            return null;
        }

        $url = UploadLimit::returnUrl($request);

        return $url === null ? null : new RedirectResponse($url, 303);
    }
}
