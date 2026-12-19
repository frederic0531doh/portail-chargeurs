<?php

namespace App\View\Composers\Admin;

use App\Support\Admin\AdminModule;
use App\Support\Admin\QueueCounts;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

/** Barre latérale et barre supérieure de l'administration. */
class ShellComposer
{
    public function __construct(private QueueCounts $queues) {}

    public function compose(View $view): void
    {
        $user = Auth::user();

        $view->with([
            'agent' => $user,
            'menu' => AdminModule::menuFor($user),
            'queues' => $this->queues->all(),
            'unreadCount' => $user->unreadNotifications()->count(),
            'unreadNotifications' => $user->unreadNotifications()->limit(5)->get(),
        ]);
    }
}
