<?php

namespace App\Actions\Ticket\Concerns;

use App\Enums\TicketStatus;
use App\Exceptions\ActionRefused;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Rules\RealDocument;
use App\Support\Files\PrivateUpload;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Règles et écritures communes aux actions de App\Actions\Ticket : champs, pièce jointe (type lu dans le contenu, disque
 * privé, chemin aléatoire, nom assaini), verrou du ticket, enregistrement d'un message.
 */
trait HandlesTicket
{
    /** @return array<string, array<int, mixed>> */
    public static function messageRules(): array
    {
        return ['body' => ['required', 'string', 'max:'.config('portail.tickets.body_max')]];
    }

    /** @return array<string, array<int, mixed>> */
    public static function attachmentRules(): array
    {
        return ['attachment' => ['bail', 'nullable', 'file', 'max:'.config('portail.tickets.attachment_max_kb'), new RealDocument]];
    }

    /** @return array<string, array<int, mixed>> sujet, message et service facultatif (slug d'un service publié) */
    public static function ticketRules(): array
    {
        return [
            'service' => ['nullable', 'string', Rule::exists('services', 'slug')->where('is_published', true)],
            'subject' => ['required', 'string', 'max:'.config('portail.tickets.subject_max')],
            ...self::messageRules(),
        ];
    }

    /**
     * Valide la saisie (textes coupés de leurs espaces) et la pièce jointe éventuelle.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, array<int, mixed>>  $rules
     * @return array<string, mixed>
     */
    private function validated(array $data, array $rules, ?UploadedFile $attachment = null): array
    {
        $data = array_intersect_key($data, $rules);
        $data = array_map(fn ($value) => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value, $data);

        $validated = Validator::make([...$data, 'attachment' => $attachment], [...$rules, ...self::attachmentRules()], [
            'service.exists' => __('domain.ticket_service'),
        ])->validate();
        unset($validated['attachment']);

        return $validated;
    }

    private function serviceId(?string $slug): ?int
    {
        return $slug === null ? null : Service::query()->where('slug', $slug)->value('id');
    }

    /**
     * Exécute `$save` dans une transaction ; `$attachment()` rend les colonnes de la pièce jointe (vides sans fichier).
     * Le fichier n'est écrit qu'à cet appel, et disparaît si la transaction échoue.
     *
     * @template T
     *
     * @param  Closure(Closure(): array<string, mixed>): T  $save
     * @return T
     */
    private function withAttachment(?UploadedFile $file, Closure $save): mixed
    {
        if ($file === null) {
            return DB::transaction(fn () => $save(fn () => []));
        }

        return PrivateUpload::transaction($file, 'tickets', fn (Closure $store) => $save(function () use ($store) {
            $stored = $store();

            return [
                'attachment_path' => $stored['path'],
                'attachment_name' => $stored['original_name'],
                'attachment_mime' => $stored['mime_type'],
                'attachment_size' => $stored['size'],
            ];
        }));
    }

    /** Relit le ticket sous verrou, dans la transaction de l'action. */
    private function lockTicket(Ticket $ticket): Ticket
    {
        $fresh = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());
        $ticket->setRawAttributes($fresh->getAttributes(), true);

        return $ticket->unsetRelations();
    }

    /** @throws ActionRefused ticket.closed */
    private function ensureOpen(Ticket $ticket): void
    {
        if ($ticket->status === TicketStatus::Closed) {
            throw ActionRefused::because('ticket.closed');
        }
    }

    /** @param  array<string, mixed>  $attachment  colonnes de la pièce jointe */
    private function addMessage(Ticket $ticket, ?User $author, string $body, bool $internal, bool $fromRequester, array $attachment = []): TicketMessage
    {
        $message = (new TicketMessage)->forceFill([
            'user_id' => $author?->getKey(),
            'body' => $body,
            'is_internal' => $internal,
            'from_requester' => $fromRequester,
            ...$attachment,
        ]);
        $ticket->messages()->save($message);
        $ticket->touch();

        return $message;
    }
}
