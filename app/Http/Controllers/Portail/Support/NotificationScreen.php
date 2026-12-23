<?php

namespace App\Http\Controllers\Portail\Support;

use App\Http\Controllers\Portail\App\SeminarController;
use App\Models\BscRequest;
use App\Models\FieldRequest;
use App\Models\Payment;
use App\Models\SeminarRegistration;
use App\Models\ShipperCard;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Notification en base vue dans /espace/notifications : type, titre et texte enregistrés à l'envoi (dans la langue du
 * destinataire), et adresse de l'objet. Chaque adresse mène à un écran qui refait ses propres contrôles d'accès.
 */
final class NotificationScreen
{
    /** Type (`data.type`) => icône. Un type inconnu prend la cloche. */
    private const ICONS = [
        'bsc' => 'bsc', 'dut' => 'dut', 'freight' => 'fret', 'convoy' => 'geo', 'field_request' => 'box',
        'shipper_card' => 'carte', 'seminar' => 'form', 'payment' => 'check', 'ticket' => 'ticket',
        'notice' => 'bell', 'broadcast' => 'bell', 'organization' => 'org', 'account' => 'org',
    ];

    /** @return array{type: string, label: string, icon: string, title: string, body: ?string, url: ?string} */
    public static function present(DatabaseNotification $notification, User $user): array
    {
        $data = is_array($notification->data) ? $notification->data : [];
        $type = is_string($data['type'] ?? null) ? $data['type'] : '';
        $title = is_string($data['title'] ?? null) && filled($data['title']) ? $data['title'] : __('portail.notifications.untitled');
        $known = array_key_exists($type, self::ICONS);

        return [
            'type' => $type,
            'label' => $known ? __('portail.notifications.types.'.$type) : __('portail.notifications.untitled'),
            'icon' => self::ICONS[$type] ?? 'bell',
            'title' => $title,
            'body' => is_string($data['body'] ?? null) && filled($data['body']) ? $data['body'] : null,
            'url' => self::url($type, $data, $user),
        ];
    }

    /** @param  array<string, mixed>  $data */
    private static function url(string $type, array $data, User $user): ?string
    {
        $uuid = is_string($data['uuid'] ?? null) && $data['uuid'] !== '' ? $data['uuid'] : null;

        return match ($type) {
            'bsc' => $uuid ? route('app.bsc.show', $uuid) : null,
            'dut' => $uuid ? route('app.dut.show', $uuid) : null,
            'convoy' => $uuid ? route('app.convoys.show', $uuid) : null,
            'field_request' => $uuid ? route('app.field.show', $uuid) : null,
            'freight' => ($data['event'] ?? null) === 'capacity_moderated' || ! $uuid ? route('app.freight.index') : route('app.freight.offers.show', $uuid),
            'ticket' => $uuid ? route('app.tickets.show', $uuid) : route('app.tickets.index'),
            'shipper_card' => route('app.card'),
            'seminar' => route('app.card').SeminarController::ANCHOR,
            'organization' => route('app.organization'),
            'notice' => route('home').'#aide',
            'payment' => $uuid ? self::payableUrl($uuid, $user) : null,
            default => null,
        };
    }

    /** Dossier payé (BSC, carte, demande de terrain, inscription), cherché dans les structures de la personne seulement. */
    private static function payableUrl(string $uuid, User $user): ?string
    {
        $payable = Payment::query()->where('uuid', $uuid)->whereIn('organization_id', $user->organizations->modelKeys())
            ->first()?->payable;

        return match (true) {
            $payable instanceof BscRequest => route('app.bsc.show', $payable),
            $payable instanceof FieldRequest => route('app.field.show', $payable),
            $payable instanceof ShipperCard => route('app.card'),
            $payable instanceof SeminarRegistration => route('app.card').SeminarController::ANCHOR,
            default => null,
        };
    }
}
