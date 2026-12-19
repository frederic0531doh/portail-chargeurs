<?php

namespace App\Http\Resources\V1;

use App\Models\OrganizationDocument;
use App\Support\Files\PrivateFile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;

/** @mixin OrganizationDocument */
class OrganizationDocumentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $editable = Gate::allows('delete', $this->resource);

        return [
            'uuid' => $this->uuid,
            'kind' => $this->kind->value,
            'kind_label' => $this->kind->label(),
            'name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'size' => $this->size,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'comment' => $this->comment,
            // Adresse signée, valable 15 minutes, à appeler avec le jeton.
            'download_url' => URL::temporarySignedRoute('api.v1.organization.documents.download', now()->addMinutes(PrivateFile::LINK_MINUTES), [
                'document' => $this->uuid,
            ]),
            'actions' => ['can_replace' => $editable, 'can_delete' => $editable],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
