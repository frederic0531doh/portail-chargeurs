<?php

namespace Database\Factories;

use App\Enums\DocumentKind;
use App\Models\Document;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** @extends Factory<Document> */
class DocumentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title_fr' => fake()->sentence(3),
            'kind' => DocumentKind::Guide,
            'is_published' => true,
        ];
    }

    /** Fichier PDF déposé sur le disque privé, comme par CreateDocument (à utiliser avec `Storage::fake('private')`). */
    public function stored(): static
    {
        return $this->state(fn () => [
            'path' => Document::FOLDER.'/'.Str::uuid().'.pdf',
            'size' => 16,
        ])->afterMaking(function (Document $document) {
            $document->forceFill(['disk' => Document::DISK, 'original_name' => 'document.pdf', 'mime_type' => 'application/pdf']);
        })->afterCreating(function (Document $document) {
            Storage::disk(Document::DISK)->put($document->path, '%PDF-1.4 essai');
        });
    }

    public function unpublished(): static
    {
        return $this->state(fn () => ['is_published' => false]);
    }
}
