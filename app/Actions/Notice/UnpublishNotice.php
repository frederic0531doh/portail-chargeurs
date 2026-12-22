<?php

namespace App\Actions\Notice;

use App\Actions\Notice\Concerns\SetsNoticePublication;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Retire un avis de la publication. `published_at` est gardé ; les notifications déjà reçues restent. */
class UnpublishNotice
{
    use SetsNoticePublication;

    /** @return bool faux si l'avis n'était pas publié */
    public function handle(Notice $notice, User $by): bool
    {
        Gate::forUser($by)->authorize('publish', $notice);

        return $this->setPublication($notice, false, $by);
    }
}
