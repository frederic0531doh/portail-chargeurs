<?php

namespace App\Http\Resources\V1;

use App\Models\ObservatoryPublication;
use App\Support\Files\PrivateFile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ObservatoryPublication */
class ObservatoryPublicationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $hasFile = filled($this->path);

        return [
            'uuid' => $this->uuid,
            'kind' => $this->kind->value,
            'kind_label' => $this->kind->label(),
            'title' => $this->t('title'),
            'summary' => $this->t('summary'),
            'published_at' => $this->published_at?->toIso8601String(),
            'is_public' => $this->is_public,
            'file' => $hasFile ? ['mime_type' => $this->mime_type, 'size' => $this->size] : null,
            // Adresse signée ; pour une publication réservée, à appeler avec le jeton.
            'download_url' => $hasFile
                ? url()->temporarySignedRoute('api.v1.observatory.publications.download', now()->addMinutes(PrivateFile::LINK_MINUTES), ['publication' => $this->uuid])
                : null,
        ];
    }
}
