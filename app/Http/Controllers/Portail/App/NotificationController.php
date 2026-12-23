<?php

namespace App\Http\Controllers\Portail\App;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\NotificationScreen;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Centre de notifications de l'espace chargeur (pas de maquette) : notifications en base de la personne connectée,
 * non lues ou toutes. Ouvrir une notification la marque comme lue. Le compteur de la cloche (AppTopbar) lit les mêmes
 * données : App\Support\Shipper\Counters::notifications().
 */
class NotificationController extends Controller
{
    public const PER_PAGE = 20;

    /** Filtre `?filtre=toutes` ; sans filtre, les non lues. */
    public const ALL = 'toutes';

    public function index(Request $request): View|RedirectResponse
    {
        $filter = $request->query('filtre');
        abort_unless($filter === null || $filter === self::ALL, 404);

        $user = $request->user();
        $query = $filter === self::ALL ? $user->notifications() : $user->unreadNotifications();
        $list = $query->latest()->latest('id')->paginate(self::PER_PAGE)->appends(array_filter(['filtre' => $filter]));

        if ($list->isEmpty() && $list->currentPage() > 1) {
            return redirect($list->url($list->lastPage()));
        }

        return view('portail.app.notifications', [
            'list' => $list,
            'filter' => $filter,
            'items' => $list->getCollection()->map(fn (DatabaseNotification $notification) => [
                'notification' => $notification, ...NotificationScreen::present($notification, $user),
            ]),
            'unreadCount' => $user->unreadNotifications()->count(),
        ]);
    }

    /** Ouvre l'objet de la notification et la marque comme lue ; sans objet, retour à la liste. */
    public function open(Request $request, string $notification): RedirectResponse
    {
        $notification = $this->find($request, $notification);
        $notification->markAsRead();
        $url = NotificationScreen::present($notification, $request->user())['url'];

        return $url ? redirect()->to($url) : to_route('app.notifications', ['filtre' => self::ALL]);
    }

    public function read(Request $request, string $notification): RedirectResponse
    {
        $this->find($request, $notification)->markAsRead();

        return back()->with('success', __('portail.notifications.flash.read'));
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return to_route('app.notifications')->with('success', __('portail.notifications.flash.read_all'));
    }

    /** Notification de la personne connectée seulement (404 sinon). */
    private function find(Request $request, string $id): DatabaseNotification
    {
        return $request->user()->notifications()->whereKey($id)->firstOrFail();
    }
}
