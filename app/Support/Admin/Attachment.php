<?php

namespace App\Support\Admin;

use App\Enums\Contracts\Status;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** Pièce présentée par <x-admin.document-viewer>. */
final readonly class Attachment
{
    public const LINK_MINUTES = 30;

    /** @param  list<RecordAction>  $actions  décisions possibles sur cette pièce */
    public function __construct(
        public string $label,
        public string $name,
        public string $url,
        public ?Status $status = null,
        public ?string $comment = null,
        public array $actions = [],
        public ?string $note = null,
    ) {}

    /**
     * Pièce d'une structure ou d'un BSC : lien signé et temporaire, contrôlé aussi par la policy du dossier.
     *
     * @param  list<RecordAction>  $actions
     */
    public static function fromModel(Model $document, array $actions = [], ?string $note = null): self
    {
        return new self(
            label: $document->kind->label(),
            name: $document->original_name ?? $document->kind->label(),
            url: URL::temporarySignedRoute('admin.attachments.show', now()->addMinutes(self::LINK_MINUTES), [
                'type' => $document->getMorphClass(),
                'uuid' => $document->uuid,
            ]),
            status: $document->currentStatus(),
            comment: $document->comment,
            actions: $actions,
            note: $note,
        );
    }

    /** `pdf`, `image`, ou null : téléchargement seulement. */
    public function preview(): ?string
    {
        return match (Str::lower(pathinfo($this->name, PATHINFO_EXTENSION))) {
            'pdf' => 'pdf',
            'jpg', 'jpeg', 'png', 'webp' => 'image',
            default => null,
        };
    }
}
