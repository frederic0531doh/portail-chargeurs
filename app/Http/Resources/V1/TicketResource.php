<?php

namespace App\Http\Resources\V1;

use App\Models\Ticket;
use App\Support\Files\PrivateFile;
use App\Support\Ticket\TicketAbilities;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * Ticket vu par le demandeur. Les notes internes n'y figurent jamais : compteurs et messages lus par
 * Ticket::visibleMessages(). Relations attendues : `organization`, `service` ; `visible_messages_count`,
 * `visible_messages_max_created_at` (TicketController::RELATIONS).
 *
 * @mixin Ticket
 */
class TicketResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $request->user() ?? SeminarSessionResource::reader($request); // POST /tickets : route sans garde obligatoire

        return [
            'uuid' => $this->uuid,
            'reference' => $this->reference,
            'organization' => $this->organization ? ['uuid' => $this->organization->uuid, 'legal_name' => $this->organization->legal_name] : null,
            'service' => $this->service ? ['slug' => $this->service->slug, 'title' => $this->service->t('title')] : null,
            'subject' => $this->subject,
            'body' => $this->body,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'status_color' => $this->status->color(),
            'requester' => ['name' => $this->name, 'is_me' => $user !== null && $this->user_id === $user->getKey()],
            'is_assigned' => $this->assigned_to !== null,
            'attachment' => $this->hasAttachment() ? self::attachment($this->attachment_name, $this->attachment_mime, $this->attachment_size,
                url()->temporarySignedRoute('api.v1.tickets.attachment', now()->addMinutes(PrivateFile::LINK_MINUTES), ['ticket' => $this->uuid])) : null,
            'messages_count' => (int) ($this->visible_messages_count ?? 0),
            'last_message_at' => $this->visible_messages_max_created_at ? Carbon::parse($this->visible_messages_max_created_at, 'UTC')->toIso8601String() : null,
            'actions' => $user ? TicketAbilities::for($user, $this->resource) : ['can_reply' => false, 'can_close' => false],
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /** @return array{name: string|null, mime_type: string|null, size: int|null, download_url: string} */
    public static function attachment(?string $name, ?string $mime, ?int $size, string $url): array
    {
        return ['name' => $name, 'mime_type' => $mime, 'size' => $size, 'download_url' => $url];
    }
}
