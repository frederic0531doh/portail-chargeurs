<?php

namespace App\Http\Resources\V1;

use App\Enums\BscDocumentKind;
use App\Models\BscRequest;
use App\Support\Bsc\BscFields;
use App\Support\Bsc\RequiredDocuments;
use Illuminate\Http\Request;

/** @mixin BscRequest */
class BscDetailResource extends BscResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $required = app(RequiredDocuments::class);
        $guceStatus = $this->guceStatusForShipper();

        return [
            ...parent::toArray($request),
            'missing_fields' => $this->isEditable() ? BscFields::missing($this->resource) : [],
            'required_documents' => [
                'kinds' => array_map(fn (BscDocumentKind $kind) => ['kind' => $kind->value, 'label' => $kind->label()], $required->kinds()),
                'unspecified' => $required->unspecified(), // encore [à fournir] par l'OIC
            ],
            'documents' => BscDocumentResource::collection($this->documents),
            'payment' => $this->latestPayment ? new PaymentResource($this->latestPayment->setRelation('payable', $this->resource)) : null,
            'guce' => $guceStatus ? [
                'status' => $guceStatus->value,
                'status_label' => $guceStatus->label(),
                'reference' => $this->guce_reference,
            ] : null,
        ];
    }
}
