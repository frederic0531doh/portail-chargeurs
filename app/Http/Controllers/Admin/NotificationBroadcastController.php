<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Notice\SendNotificationBroadcast;
use App\Enums\BroadcastChannel;
use App\Enums\NoticePushTarget;
use App\Enums\ShipperProfile;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SendBroadcastRequest;
use App\Models\NotificationBroadcast;
use App\Models\Organization;
use App\Support\Notice\NoticeRecipients;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Notifications (rôles editor et super_admin) : envoi ciblé d'un message libre de l'OIC, en push et/ou par e-mail
 * (SendNotificationBroadcast, mêmes destinataires que les avis), et historique des envois. Aucun message n'est écrit à
 * la place de l'OIC.
 */
class NotificationBroadcastController extends Controller
{
    private const PER_PAGE = 20;

    public function index(): View
    {
        return view('admin.broadcasts.index', [
            'broadcasts' => NotificationBroadcast::query()->with('sender', 'targetOrganization')->latest()->latest('id')->paginate(self::PER_PAGE),
            'targets' => NoticePushTarget::options(),
            'profiles' => ShipperProfile::options(),
            'channels' => collect(BroadcastChannel::cases())->mapWithKeys(fn (BroadcastChannel $channel) => [$channel->value => [
                'label' => $channel->label(),
                'hint' => $channel === BroadcastChannel::Push
                    ? 'Centre de notifications du portail et de l’application, et notification sur le téléphone.'
                    : 'Message à l’adresse vérifiée de chaque destinataire.',
            ]])->all(),
            'recipients' => $this->recipientCounts(),
            'organizations' => Organization::query()->orderBy('legal_name')->orderBy('id')->get(['uuid', 'legal_name', 'profile']),
        ]);
    }

    /** Refus `broadcast.no_recipients` : rien n'est enregistré ni envoyé. */
    public function store(SendBroadcastRequest $request, SendNotificationBroadcast $action): RedirectResponse
    {
        try {
            $broadcast = $action->handle($request->user(), $request->validated());
        } catch (ActionRefused $e) {
            return redirect()->route('admin.notifications.index')->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.notifications.show', $broadcast)->with('success', sprintf(
            'Message envoyé à %s %s. L’envoi se poursuit en arrière-plan ; son état figure ci-dessous.',
            number_format($broadcast->recipients, 0, ',', "\u{202F}"),
            $broadcast->recipients > 1 ? 'chargeurs' : 'chargeur',
        ));
    }

    public function show(NotificationBroadcast $broadcast): View
    {
        return view('admin.broadcasts.show', ['broadcast' => $broadcast->load('sender', 'targetOrganization')]);
    }

    /** @return array<string, int> `all` ou valeur de profil => destinataires (NoticeRecipients), comme pour les avis */
    private function recipientCounts(): array
    {
        $counts = ['all' => NoticeRecipients::query(NoticePushTarget::All)->count()];

        foreach (ShipperProfile::cases() as $profile) {
            $counts[$profile->value] = NoticeRecipients::query(NoticePushTarget::Profile, $profile)->count();
        }

        return $counts;
    }
}
