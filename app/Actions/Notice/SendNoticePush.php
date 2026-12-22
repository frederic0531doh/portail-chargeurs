<?php

namespace App\Actions\Notice;

use App\Enums\NoticePushTarget;
use App\Enums\ShipperProfile;
use App\Exceptions\ActionRefused;
use App\Jobs\Notice\SendNoticePushJob;
use App\Models\Device;
use App\Models\Notice;
use App\Models\Organization;
use App\Models\User;
use App\Support\Notice\NoticeRecipients;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Envoie un avis publié et non échu en notification (base et push FCM) à tous les chargeurs, à ceux d'un profil ou aux
 * membres d'une structure (NoticeRecipients). **Un seul envoi par avis** : pas de renvoi. L'avis est marqué
 * (`push_sent_at`, cible, nombre de destinataires), puis l'envoi part en file par lots (SendNoticePushJob).
 */
class SendNoticePush
{
    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'target' => ['required', Rule::enum(NoticePushTarget::class)],
            'profile' => ['exclude_unless:target,profile', 'required', Rule::enum(ShipperProfile::class)],
            'organization' => ['exclude_unless:target,organization', 'required', 'uuid', Rule::exists('organizations', 'uuid')],
        ];
    }

    /**
     * @param  array{target?: string, profile?: string, organization?: string}  $data  `organization` : `uuid` de la structure
     * @return int nombre de destinataires
     *
     * @throws ActionRefused notice.push_unpublished, notice.push_expired, notice.push_already_sent, notice.push_no_recipients
     */
    public function handle(Notice $notice, User $by, array $data): int
    {
        Gate::forUser($by)->authorize('sendPush', $notice);
        $data = Validator::make(Arr::only($data, array_keys(self::rules())), self::rules())->validate();

        $target = NoticePushTarget::from($data['target']);
        $profile = isset($data['profile']) ? ShipperProfile::from($data['profile']) : null;
        $organization = isset($data['organization']) ? Organization::query()->where('uuid', $data['organization'])->firstOrFail() : null;

        return DB::transaction(function () use ($notice, $by, $target, $profile, $organization) {
            $fresh = Notice::query()->lockForUpdate()->findOrFail($notice->getKey());
            $notice->setRawAttributes($fresh->getAttributes(), true);

            match (true) {
                ! $notice->is_published => throw ActionRefused::because('notice.push_unpublished'),
                $notice->isExpired() => throw ActionRefused::because('notice.push_expired'),
                $notice->push_sent_at !== null => throw ActionRefused::because('notice.push_already_sent'),
                default => null,
            };

            $recipients = NoticeRecipients::query($target, $profile, $organization?->getKey());
            $count = $recipients->count();

            if ($count === 0) {
                throw ActionRefused::because('notice.push_no_recipients', status: 422);
            }

            $devices = Device::query()->whereIn('user_id', $recipients->select('users.id'))->count();

            $notice->forceFill([
                'push_sent_at' => now(),
                'push_target' => $target,
                'push_target_profile' => $profile,
                'push_target_organization_id' => $organization?->getKey(),
                'push_recipients' => $count,
            ])->save();

            $notice->logActivity('notice.push_sent', array_filter([
                'target' => $target->value,
                'profile' => $profile?->value,
                'organization' => $organization?->uuid,
                'recipients' => $count,
                'devices' => $devices,
            ], fn (mixed $value) => $value !== null), $by);

            SendNoticePushJob::dispatch($notice->withoutRelations())->afterCommit();

            return $count;
        });
    }
}
