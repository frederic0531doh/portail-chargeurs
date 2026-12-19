{{-- Membres et invitations, pour un titulaire. Le dernier titulaire actif garde son rôle (hasOtherActiveOwner). --}}
@php
    use App\Enums\OrganizationInvitationStatus;
    use App\Enums\OrganizationRole;
    use App\Support\DisplayDate;

    $roles = OrganizationRole::options();
    $invites = old('formulaire') === 'invitation';
@endphp
<dl class="dc-dl og-dl">
    @foreach ($roles as $value => $label)<dt>{{ $label }}</dt><dd class="og-role">{{ __('portail.organization.roles_about')[$value] }}</dd>@endforeach
</dl>

<ul class="dc-files">
    @foreach ($members as $member)
        @php
            $memberRole = $member->membership->role;
            $isLast = $memberRole === OrganizationRole::Owner && ! $organization->hasOtherActiveOwner($member);
            $isMe = $member->is($user);
        @endphp
        <li>
            <div>
                <span class="dc-file"><b>{{ $member->name }}</b>@if ($isMe) <span class="ep-xs">({{ __('portail.organization.members.me') }})</span>@endif <x-portail.status-badge :label="$memberRole->label()" color="info" />
                    @if (! $member->is_active)<x-portail.status-badge :label="__('portail.organization.members.disabled')" color="wait" />@elseif (! $member->hasVerifiedEmail())<x-portail.status-badge :label="__('portail.organization.members.unverified')" color="wait" />@endif
                </span>
                <span class="ep-sm dc-name">{{ $member->email }}</span>
                <span class="ep-xs">{{ __('portail.organization.members.since', ['date' => DisplayDate::format($member->membership->accepted_at)]) }}</span>
                @if ($isLast)<p class="ep-xs">{{ __('portail.organization.members.last_owner') }}</p>@endif
            </div>
            @unless ($isLast)
                <div class="og-actions">
                    <x-portail.disclosure :label="__('portail.organization.members.change_role')" :context="$member->name">
                        <form method="post" action="{{ route('app.organization.members.update', [$organization, $member]) }}" class="dc-form" data-once>
                            @csrf @method('put')
                            <x-portail.field name="role" type="select" :id="'f-role-'.$member->uuid" bag="role" :old="false" :label="__('portail.organization.members.new_role')" :value="$memberRole->value" :options="$roles" :help="$isMe ? __('portail.organization.members.own_role') : null" />
                            <x-portail.pill variant="blue" type="submit" small class="og-submit">{{ __('portail.organization.members.change_confirm') }}</x-portail.pill>
                        </form>
                    </x-portail.disclosure>
                    @unless ($isMe)
                        <x-portail.disclosure :label="__('portail.organization.members.remove')" :context="$member->name" danger>
                            <p class="ep-sm">{{ __('portail.organization.members.remove_text') }}</p>
                            <form method="post" action="{{ route('app.organization.members.destroy', [$organization, $member]) }}" data-once>
                                @csrf @method('delete')
                                <x-portail.pill variant="line" type="submit" small>{{ __('portail.organization.members.remove_confirm') }}</x-portail.pill>
                            </form>
                        </x-portail.disclosure>
                    @endunless
                </div>
            @endunless
        </li>
    @endforeach
</ul>

<h3 class="ep-h4 og-section" id="invitations">{{ __('portail.organization.invitations.title') }}</h3>
@if ($invitations->isEmpty())
    <p class="ep-sm">{{ __('portail.organization.invitations.none') }}</p>
@else
    <ul class="dc-files">
        @foreach ($invitations as $invitation)
            @php
                $state = $invitation->status();
                $until = $state === OrganizationInvitationStatus::Expired ? 'expired' : 'expires';
            @endphp
            <li>
                <div>
                    <span class="dc-file"><b class="dc-name">{{ $invitation->email }}</b> <x-portail.status-badge :status="$state" /></span>
                    <span class="ep-sm">{{ $invitation->role->label() }}</span>
                    <span class="ep-xs">{{ __('portail.organization.invitations.'.$until, ['date' => DisplayDate::format($invitation->expires_at)]) }}</span>
                </div>
                <form method="post" action="{{ route('app.organization.invitations.resend', [$organization, $invitation]) }}" class="og-inline" data-once>
                    @csrf
                    <x-portail.pill variant="line" type="submit" small>{{ __('portail.organization.invitations.resend') }}<span class="sr-only"> {{ $invitation->email }}</span></x-portail.pill>
                </form>
                <div class="og-actions">
                    <x-portail.disclosure :label="__('portail.organization.invitations.cancel')" :context="$invitation->email" danger>
                        <p class="ep-sm">{{ __('portail.organization.invitations.cancel_text') }}</p>
                        <form method="post" action="{{ route('app.organization.invitations.destroy', [$organization, $invitation]) }}" data-once>
                            @csrf @method('delete')
                            <x-portail.pill variant="line" type="submit" small>{{ __('portail.organization.invitations.cancel_confirm') }}</x-portail.pill>
                        </form>
                    </x-portail.disclosure>
                </div>
            </li>
        @endforeach
    </ul>
@endif

<form method="post" action="{{ route('app.organization.invitations.store', $organization) }}" class="dc-form" novalidate data-once>
    @csrf
    <input type="hidden" name="formulaire" value="invitation">
    <fieldset class="plain dc-upload">
        <legend class="ep-label">{{ __('portail.organization.invitations.add') }}</legend>
        <p class="ep-sm">{{ __('portail.organization.invitations.text', ['days' => config('portail.organization.invitation_ttl_days')]) }}</p>
        <div class="ep-form">
            <x-portail.field name="email" type="email" id="f-invite-email" bag="invitation" :old="$invites" :label="__('portail.organization.invitations.email')" required :mark="false" maxlength="255" autocomplete="off" />
            <x-portail.field name="role" type="select" id="f-invite-role" bag="invitation" :old="$invites" :label="__('portail.organization.invitations.role')" :value="OrganizationRole::Agent->value" :options="$roles" required :mark="false" />
        </div>
        <x-portail.pill variant="blue" type="submit" icon="plus">{{ __('portail.organization.invitations.send') }}</x-portail.pill>
    </fieldset>
</form>
