<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use App\Models\Concerns\HasUuid;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['service_id', 'question_fr', 'question_en', 'answer_fr', 'answer_en', 'position', 'is_published'])]
class Faq extends Model
{
    use HasFactory, HasTranslations, HasUuid, LogsActivity, SoftDeletes;

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
        ];
    }

    /**
     * Vrai si la question et la réponse, dans la langue affichée, sont complètes : ni vides, ni porteuses d'un passage
     * entre crochets encore attendu de l'OIC. Seule règle d'affichage d'une question publiée, sur le web et dans l'API.
     * `'fr'` : règle de publication (App\Actions\Service\PublishFaq).
     */
    public function isAnswered(?string $locale = null): bool
    {
        return collect([$this->t('question', $locale), $this->t('answer', $locale)])
            ->every(fn (?string $text) => filled($text) && ! preg_match('/\[[^\]]*\]/u', $text));
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
