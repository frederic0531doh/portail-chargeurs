<?php

namespace App\Actions\Document\Concerns;

use App\Exceptions\ActionRefused;
use App\Models\Document;
use App\Models\Service;
use App\Models\User;

/** Fiche d'un document : même règle que LinkServiceDocument, et trace au journal de la fiche. */
trait LinksDocumentService
{
    /**
     * Refuse le passage direct d'une fiche à une autre : le document est d'abord à détacher.
     *
     * @throws ActionRefused service.document_elsewhere
     */
    private function ensureServiceChangeAllowed(?int $current, ?int $requested): void
    {
        if ($current !== null && $requested !== null && $current !== $requested) {
            throw ActionRefused::because('service.document_elsewhere');
        }
    }

    /** Écrit `service.document_linked` ou `service.document_unlinked` sur les fiches concernées. */
    private function logServiceChange(Document $document, ?int $before, ?int $after, User $by): void
    {
        if ($before === $after) {
            return;
        }

        $services = Service::query()->whereKey(array_filter([$before, $after]))->get()->keyBy('id');

        if ($before !== null && $services->has($before)) {
            $services[$before]->logActivity('service.document_unlinked', ['document' => $document->uuid], $by);
        }

        if ($after !== null && $services->has($after)) {
            $services[$after]->logActivity('service.document_linked', ['document' => $document->uuid], $by);
        }
    }

    /** `slug` de la fiche, pour le journal du document. */
    private function serviceSlug(?int $serviceId): ?string
    {
        return $serviceId === null ? null : Service::query()->whereKey($serviceId)->value('slug');
    }
}
