<?php

namespace App\Actions\Notice;

use App\Enums\BroadcastChannel;
use App\Enums\NoticePushTarget;
use App\Enums\ShipperProfile;
use App\Exceptions\ActionRefused;
use App\Jobs\Notice\SendNotificationBroadcastJob;
use App\Models\Device;
use App\Models\NotificationBroadcast;
use App\Models\Organization;
use App\Models\User;
use App\Support\Notice\NoticeRecipients;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Envoi ciblé d'un message libre de l'OIC (`/admin/notifications`), en push (centre de notifications et FCM) et/ou par
 * e-mail, à tous les chargeurs, à un profil ou à une structure : mêmes destinataires que les avis (NoticeRecipients).
 * L'envoi est enregistré (historique, sans aucune adresse), puis part en file par lots (SendNotificationBroadcastJob).
 */
class SendNotificationBroadcast
{
    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'title_fr' => ['required', 'string', 'max:120'],
            'title_en' => ['nullable', 'string', 'max:120'],
            'body_fr' => ['required', 'string', 'max:1000'],
            'body_en' => ['nullable', 'string', 'max:1000'],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => ['required', 'distinct', Rule::enum(BroadcastChannel::class)],
            'target' => ['required', Rule::enum(NoticePushTarget::class)],
            'profile' => ['exclude_unless:target,profile', 'required', Rule::enum(ShipperProfile::class)],
            'organization' => ['exclude_unless:target,organization', 'required', 'uuid', Rule::exists('organizations', 'uuid')],
        ];
    }

    /**
     * @param  array<string, mixed>  $data  champs de rules() ; `organization` : `uuid` de la structure
     *
     * @throws ActionRefused broadcast.no_recipients (422)
     */
    public function handle(User $by, array $data): NotificationBroadcast
    {
        Gate::forUser($by)->authorize('create', NotificationBroadcast::class);
        $data = array_map(fn ($value) => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value, Arr::only($data, array_keys(self::rules())));
        $data = Validator::make($data, self::rules())->validate();

        $target = NoticePushTarget::from($data['target']);
        $profile = isset($data['profile']) ? ShipperProfile::from($data['profile']) : null;
        $organization = isset($data['organization']) ? Organization::query()->where('uuid', $data['organization'])->firstOrFail() : null;
        $channels = array_values(array_unique($data['channels']));

        return DB::transaction(function () use ($by, $data, $target, $profile, $organization, $channels) {
            $recipients = NoticeRecipients::query($target, $profile, $organization?->getKey());
            $count = $recipients->count();

            if ($count === 0) {
                throw ActionRefused::because('broadcast.no_recipients', status: 422);
            }

            $devices = in_array(BroadcastChannel::Push->value, $channels, true)
                ? Device::query()->whereIn('user_id', $recipients->select('users.id'))->count()
                : 0;

            $broadcast = (new NotificationBroadcast)->forceFill([
                'sent_by' => $by->getKey(),
                'title_fr' => $data['title_fr'],
                'title_en' => $data['title_en'] ?? null,
                'body_fr' => $data['body_fr'],
                'body_en' => $data['body_en'] ?? null,
                'channels' => $channels,
                'target' => $target,
                'target_profile' => $profile,
                'target_organization_id' => $organization?->getKey(),
                'recipients' => $count,
                'devices' => $devices,
            ]);
            $broadcast->save();

            $broadcast->logActivity('notification_broadcast.sent', array_filter([
                'target' => $target->value,
                'profile' => $profile?->value,
                'organization' => $organization?->uuid,
                'channels' => $channels,
                'recipients' => $count,
            ], fn (mixed $value) => $value !== null), $by);

            SendNotificationBroadcastJob::dispatch($broadcast->withoutRelations())->afterCommit();

            return $broadcast;
        });
    }
}
