<?php

namespace App\Http\Resources\V1;

use App\Models\BscDocument;
use App\Support\Files\PrivateFile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;

/** @mixin BscDocument */
class BscDocumentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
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
            'download_url' => URL::temporarySignedRoute('api.v1.bsc.documents.download', now()->addMinutes(PrivateFile::LINK_MINUTES), [
                'bsc' => $this->bscRequest->uuid,
                'document' => $this->uuid,
            ]),
            'actions' => ['can_delete' => Gate::allows('delete', $this->resource)],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
