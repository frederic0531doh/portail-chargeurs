<?php

namespace App\Actions\Service;

use App\Actions\Service\Concerns\SetsPublication;
use App\Exceptions\ActionRefused;
use App\Models\Faq;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Publie une question complète en français (Faq::isAnswered('fr') : ni vide, ni passage entre crochets). Une question
 * déjà publiée dont le texte redevient incomplet reste publiée : elle est masquée, puis reparaît seule.
 */
class PublishFaq
{
    use SetsPublication;

    /**
     * @return bool faux si la question était déjà publiée
     *
     * @throws ActionRefused faq.not_answered
     */
    public function handle(Faq $faq, User $by): bool
    {
        Gate::forUser($by)->authorize('publish', Service::class);

        return $this->setPublication($faq, true, 'faq.published', $by, function (Faq $faq) {
            if (! $faq->isAnswered('fr')) {
                throw ActionRefused::because('faq.not_answered');
            }
        });
    }
}
