<?php

namespace App\Http\Resources\V1;

use App\Models\TicketMessage;
use App\Support\Files\PrivateFile;
use Illuminate\Http\Request;

/** Détail : ajoute `messages`, **messages visibles seulement** (relation `visibleMessages.user`). Le nom des agents n'est pas communiqué. */
class TicketDetailResource extends TicketResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $expires = now()->addMinutes(PrivateFile::LINK_MINUTES);

        return [
            ...parent::toArray($request),
            'messages' => $this->visibleMessages->map(fn (TicketMessage $message) => [
                'uuid' => $message->uuid,
                'body' => $message->body,
                'from_requester' => $message->from_requester,
                'author' => ['name' => $message->from_requester ? ($message->user?->name ?? $this->name) : __('domain.ticket_staff_author')],
                'attachment' => $message->hasAttachment() ? self::attachment($message->attachment_name, $message->attachment_mime, $message->attachment_size,
                    url()->temporarySignedRoute('api.v1.tickets.messages.attachment', $expires, ['ticket' => $this->uuid, 'message' => $message->uuid])) : null,
                'created_at' => $message->created_at?->toIso8601String(),
            ])->values(),
        ];
    }
}
