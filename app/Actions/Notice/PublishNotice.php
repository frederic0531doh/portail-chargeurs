<?php

namespace App\Actions\Notice;

use App\Actions\Notice\Concerns\SetsNoticePublication;
use App\Exceptions\ActionRefused;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Publie un avis non échu. `published_at` reçoit la date de la première publication et ne change plus ensuite (une
 * correction suivie d'une nouvelle publication ne fait pas remonter l'avis). Un avis qui commence plus tard se publie :
 * il paraît à `starts_at` (Notice::current()).
 */
class PublishNotice
{
    use SetsNoticePublication;

    /**
     * @return bool faux si l'avis était déjà publié
     *
     * @throws ActionRefused notice.expired
     */
    public function handle(Notice $notice, User $by): bool
    {
        Gate::forUser($by)->authorize('publish', $notice);

        return $this->setPublication($notice, true, $by, function (Notice $notice) {
            if ($notice->isExpired()) {
                throw ActionRefused::because('notice.expired');
            }
        });
    }
}
