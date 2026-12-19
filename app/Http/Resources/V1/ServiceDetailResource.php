<?php

namespace App\Http\Resources\V1;

use App\Models\Document;
use App\Models\Faq;
use App\Models\Service;
use App\Models\ServiceRequirement;
use App\Models\ServiceStep;
use Illuminate\Http\Request;

/** @mixin Service */
class ServiceDetailResource extends ServiceResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'body' => $this->t('body'),
            'audience' => $this->t('audience'),
            'fee_note' => $this->fee_note,
            'delay_note' => $this->delay_note,
            'steps' => $this->steps->map(fn (ServiceStep $step) => [
                'position' => $step->position,
                'title' => $step->t('title'),
                'text' => $step->t('text'),
                'requires_account' => $step->requires_account,
            ])->all(),
            'requirements' => $this->requirements->map(fn (ServiceRequirement $requirement) => [
                'label' => $requirement->t('label'),
                'is_mandatory' => $requirement->is_mandatory,
            ])->all(),
            'faqs' => $this->faqs->filter(fn (Faq $faq) => $faq->isAnswered())->values()->map(fn (Faq $faq) => [
                'question' => $faq->t('question'),
                'answer' => $faq->t('answer'),
            ])->all(),
            'documents' => $this->documents->map(fn (Document $document) => [
                'uuid' => $document->uuid,
                'title' => $document->t('title'),
                'kind' => $document->kind->value,
                'kind_label' => $document->kind->label(),
                'size' => $document->size,
                'download_url' => $document->url(), // null : fichier [à fournir]
            ])->all(),
        ];
    }
}
