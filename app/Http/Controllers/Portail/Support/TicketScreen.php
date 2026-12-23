<?php

namespace App\Http\Controllers\Portail\Support;

use App\Enums\TicketStatus;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Http\UploadedFile;

/**
 * Assistance vue par le demandeur, chargeur (/espace/assistance) ou invité (/aide/tickets/{uuid}) : filtres de la liste,
 * services proposés, limite de la pièce jointe et fil des échanges. Le fil ne lit que Ticket::visibleMessages() :
 * jamais une note interne, ni son texte ni sa pièce jointe.
 */
final class TicketScreen
{
    public const PER_PAGE = 15;

    /** Filtre de la liste (`?statut=`) => statuts ; libellé : portail.tickets.filters.<clé de LABELS>. */
    public const FILTERS = [
        'en-cours' => [TicketStatus::Received, TicketStatus::InProgress],
        'resolus' => [TicketStatus::Resolved],
        'clotures' => [TicketStatus::Closed],
    ];

    public const LABELS = ['en-cours' => 'open', 'resolus' => 'resolved', 'clotures' => 'closed'];

    /**
     * Services publiés, par slug (valeur attendue par les actions), précédés du choix « aucun service ».
     *
     * @return array<string, string>
     */
    public static function serviceOptions(Catalog $catalog, string $none): array
    {
        return ['' => $none, ...$catalog->all()->mapWithKeys(fn (Service $service) => [$service->slug => (string) $service->t('title')])->all()];
    }

    /** Plus petite limite entre le domaine (portail.tickets.attachment_max_kb) et la configuration de PHP. */
    public static function attachmentBytes(): int
    {
        return (int) min(config('portail.tickets.attachment_max_kb') * 1024, UploadedFile::getMaxFilesize());
    }

    public static function attachmentLimit(): string
    {
        return UploadLimit::format(self::attachmentBytes());
    }

    /**
     * Ouverture du ticket, puis messages visibles dans l'ordre. `$viewer` : chargeur qui lit (null pour l'invité) ;
     * ses propres messages sont signés « Vous ». Un message d'agent est signé « Assistance OIC ».
     *
     * @param  Closure(): string  $openingUrl  adresse de la pièce jointe de l'ouverture
     * @param  Closure(TicketMessage): string  $messageUrl  adresse de la pièce jointe d'un message
     * @return list<array{author: string, staff: bool, mine: bool, body: string, date: ?CarbonInterface, attachment: ?array{name: string, size: ?string, url: string}}>
     */
    public static function thread(Ticket $ticket, ?User $viewer, Closure $openingUrl, Closure $messageUrl): array
    {
        $isMine = fn (?int $userId) => $viewer !== null && $userId === $viewer->getKey();
        $opening = [
            'author' => $isMine($ticket->user_id) ? __('portail.tickets.show.you') : (string) $ticket->name,
            'staff' => false,
            'mine' => $isMine($ticket->user_id),
            'body' => (string) $ticket->body,
            'date' => $ticket->created_at,
            'attachment' => $ticket->hasAttachment() ? self::file($ticket->attachment_name, $ticket->attachment_size, $openingUrl()) : null,
        ];

        $messages = $ticket->visibleMessages()->with('user:id,name')->orderBy('id')->get()
            ->map(fn (TicketMessage $message) => [
                'author' => match (true) {
                    ! $message->from_requester => __('domain.ticket_staff_author'),
                    $isMine($message->user_id) => __('portail.tickets.show.you'),
                    default => (string) ($message->user?->name ?? $ticket->name),
                },
                'staff' => ! $message->from_requester,
                'mine' => $message->from_requester && $isMine($message->user_id),
                'body' => (string) $message->body,
                'date' => $message->created_at,
                'attachment' => $message->hasAttachment() ? self::file($message->attachment_name, $message->attachment_size, $messageUrl($message)) : null,
            ]);

        return [$opening, ...$messages->all()];
    }

    /** @return array{name: string, size: ?string, url: string} */
    private static function file(?string $name, ?int $size, string $url): array
    {
        return ['name' => (string) $name, 'size' => $size ? UploadLimit::format($size) : null, 'url' => $url];
    }
}
