<?php

namespace App\Support\Notice;

use App\Enums\NoticePushTarget;
use App\Enums\ShipperProfile;
use App\Enums\UserType;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Destinataires de l'envoi push d'un avis : chargeurs actifs, e-mail vérifié, membres (invitation acceptée) d'au moins
 * une structure ciblée, quel que soit son statut de vérification. Seule définition, pour le compte et pour l'envoi.
 */
final class NoticeRecipients
{
    /** @return Builder<User> */
    public static function query(NoticePushTarget $target, ?ShipperProfile $profile = null, ?int $organizationId = null): Builder
    {
        return User::query()
            ->where('type', UserType::Shipper)
            ->where('is_active', true)
            ->whereNotNull('email_verified_at')
            ->whereHas('organizations', fn (Builder $organizations) => match ($target) {
                NoticePushTarget::All => $organizations,
                NoticePushTarget::Profile => $organizations->where('profile', $profile),
                NoticePushTarget::Organization => $organizations->whereKey($organizationId),
            });
    }

    /** @return Builder<User> destinataires enregistrés sur l'avis (push_target*) */
    public static function forNotice(Notice $notice): Builder
    {
        return self::query($notice->push_target, $notice->push_target_profile, $notice->push_target_organization_id);
    }
}
