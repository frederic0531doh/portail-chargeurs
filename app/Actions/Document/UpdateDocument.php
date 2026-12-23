<?php

namespace App\Actions\Document;

use App\Actions\Document\Concerns\LinksDocumentService;
use App\Actions\Document\Concerns\ValidatesDocument;
use App\Exceptions\ActionRefused;
use App\Models\Document;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Modifie les textes, le type ou la fiche d'un document, publié ou non. Champs absents : inchangés. Le fichier se
 * remplace par ReplaceDocumentFile ; la publication ne change pas.
 */
class UpdateDocument
{
    use LinksDocumentService, ValidatesDocument;

    /**
     * @param  array<string, mixed>  $data  `title_fr`, `title_en`, `kind`, `service_id` ; les autres sont ignorés
     * @return bool faux si rien n'a changé
     *
     * @throws ActionRefused service.document_elsewhere
     */
    public function handle(Document $document, User $by, array $data): bool
    {
        Gate::forUser($by)->authorize('update', $document);
        $data = $this->validated($data, partial: true);

        return DB::transaction(function () use ($document, $by, $data) {
            $fresh = Document::query()->lockForUpdate()->findOrFail($document->getKey());
            $document->setRawAttributes($fresh->getAttributes(), true);

            $before = ['kind' => $document->kind->value, 'service' => $this->serviceId($document)];
            $document->fill($data);
            $fields = array_keys($document->getDirty());

            if ($fields === []) {
                return false;
            }

            $after = ['kind' => $document->kind->value, 'service' => $this->serviceId($document)];
            $this->ensureServiceChangeAllowed($before['service'], $after['service']);
            $document->save();
            $document->unsetRelation('service');

            $changes = ['fields' => $fields];
            $logged = array_keys(array_diff_assoc(array_map('strval', $after), array_map('strval', $before)));

            if ($logged !== []) {
                $slugs = fn (array $values) => array_intersect_key(
                    ['kind' => $values['kind'], 'service' => $this->serviceSlug($values['service'])],
                    array_flip($logged),
                );
                $changes['before'] = $slugs($before);
                $changes['after'] = $slugs($after);
            }

            $document->logActivity('document.updated', $changes, $by);
            $this->logServiceChange($document, $before['service'], $after['service'], $by);

            return true;
        });
    }

    private function serviceId(Document $document): ?int
    {
        return $document->service_id === null ? null : (int) $document->service_id;
    }
}
