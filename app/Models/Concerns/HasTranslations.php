<?php

namespace App\Models\Concerns;

/** Contenus en deux colonnes `*_fr` et `*_en`. */
trait HasTranslations
{
    /** `$service->t('title')` : langue courante, repli sur le français. */
    public function t(string $field, ?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();

        return ($locale === 'en' ? $this->getAttribute($field.'_en') : null) ?: $this->getAttribute($field.'_fr');
    }
}
