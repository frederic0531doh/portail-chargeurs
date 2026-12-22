<?php

namespace App\Actions\Service;

use App\Actions\Service\Concerns\SetsPublication;
use App\Models\Faq;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Masque une question sur le portail et dans l'application. Sans effet si elle est déjà masquée. */
class UnpublishFaq
{
    use SetsPublication;

    /** @return bool faux si la question était déjà masquée */
    public function handle(Faq $faq, User $by): bool
    {
        Gate::forUser($by)->authorize('publish', Service::class);

        return $this->setPublication($faq, false, 'faq.unpublished', $by);
    }
}
