<?php

namespace App\Http\Resources\V1;

use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/** @mixin Service */
class ServiceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'code' => $this->code,
            'category' => $this->category->value,
            'category_label' => $this->category->label(),
            'title' => $this->t('title'),
            'summary' => $this->t('summary'),
            'access_note' => $this->t('access_note'),
            'requires_account' => $this->requires_account,
            'icon' => $this->icon,
            'cover_url' => $this->cover_path ? Storage::disk('public')->url($this->cover_path) : null,
        ];
    }
}
