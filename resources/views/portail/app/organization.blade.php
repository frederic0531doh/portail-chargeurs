{{--
    Sans source dans la maquette : mêmes éléments que App-Documents.dc.html. Les boutons suivent OrganizationAbilities et les
    policies ; un membre sans droit lit pourquoi. `formulaire` : seule la saisie du formulaire refusé est réaffichée.
--}}
@php
    use App\Enums\OrganizationRole;
    use App\Enums\VerificationStatus;
    use App\Support\DisplayDate;

    $status = $organization->verification_status;
    $isLastOwner = $role === OrganizationRole::Owner && ! $can['can_leave'];
    $next = $can['can_resubmit'] ? 'resubmit' : $status->value;
    $contact = [
        'address' => __('portail.organization.contact.address'),
        'city' => __('portail.organization.contact.city'),
        'phone' => __('portail.auth.phone'),
        'email' => __('portail.organization.contact.email'),
    ];
@endphp
@extends('layouts.portail-app', ['active' => 'organization', 'title' => __('portail.app.organization')])

@section('content')
    <x-portail.page-title :eyebrow="__('portail.app.account')" :title="__('portail.app.organization')">@include('portail.app.account-tabs', ['tab' => 'organization'])</x-portail.page-title>

    @if ($errors->any())
        <div class="flash flash--error" role="alert"><ul class="dc-errors">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
    @endif

    <section class="ep-panel dc-next" id="statut" aria-labelledby="nom">
        <div class="dc-next-text">
            <x-portail.status-badge :status="$status" />
            <h2 class="ep-h3 og-break" id="nom">{{ $organization->legal_name }}</h2>
            @if ($status === VerificationStatus::Rejected && filled($organization->rejection_reason))
                <p class="dc-reason">{{ __('portail.dashboard.reason', ['reason' => $organization->rejection_reason]) }}</p>
            @endif
            <p class="ep-txt">{{ __('portail.organization.next.'.$next) }}</p>
            @if ($status === VerificationStatus::Verified && $organization->verified_at)<p class="ep-sm">{{ __('portail.organization.verified_at', ['date' => DisplayDate::format($organization->verified_at)]) }}</p>@endif
        </div>
        <div class="dc-actions">
            @if ($can['can_resubmit'])<x-portail.pill href="#informations" icon="arrow">{{ __('portail.organization.fix') }}</x-portail.pill>@endif
            @if ($status === VerificationStatus::Pending && $can['can_add_document'])<x-portail.pill variant="line" href="#pieces">{{ __('portail.organization.add_documents') }}</x-portail.pill>@endif
            @if (in_array($status, [VerificationStatus::Rejected, VerificationStatus::Suspended], true))<x-portail.pill variant="line" :href="route('help')">{{ __('portail.help.contact') }}</x-portail.pill>@endif
        </div>
    </section>

    @if ($others->isNotEmpty())
        <section class="ep-card og-section" id="structures" aria-labelledby="titre-structures">
            <h2 class="ep-h3" id="titre-structures">{{ __('portail.organization.switch.title') }}</h2>
            <p class="ep-sm og-break">{{ __('portail.organization.others', ['current' => $organization->legal_name]) }} {{ __('portail.organization.switch.note') }}</p>
            <x-portail.organization-choices :organizations="$user->organizations" :current="$organization" class="os-list--wide" />
        </section>
    @endif

    <div class="dc-columns">
        <div class="dc-main dc-stack">
            <section class="ep-card og-section" id="informations" aria-labelledby="titre-informations">
                <h2 class="ep-h3" id="titre-informations">{{ __('portail.organization.identity.title') }}</h2>
                @if ($can['can_resubmit'])
                    <p class="ep-sm">{{ __('portail.organization.identity.resubmit_text') }}</p>
                    @include('portail.app.organization.identity-form', ['resubmit' => true])
                @else
                    <dl class="dc-dl og-dl">
                        <dt>{{ __('portail.auth.legal_name') }}</dt><dd>{{ $organization->legal_name }}</dd>
                        <dt>{{ __('portail.organization.identity.profile') }}</dt><dd>{{ $organization->profile->label() }}</dd>
                        <dt>{{ __('portail.auth.ncc') }}</dt><dd>{{ $organization->ncc }}</dd>
                        <dt>{{ __('portail.auth.rccm') }}</dt><dd>{{ $organization->rccm }}</dd>
                    </dl>
                    @if ($can['can_change_identity'])
                        <x-portail.disclosure :label="__('portail.organization.identity.change')" :open="$errors->getBag('identity')->any()">
                            <p class="dc-blocked" id="consequence">{{ __('portail.organization.identity.warning') }}</p>
                            @include('portail.app.organization.identity-form', ['resubmit' => false])
                        </x-portail.disclosure>
                    @else
                        <p class="ep-sm">{{ __('portail.organization.identity.locked.'.$status->value) }}</p>
                    @endif
                @endif
            </section>

            <section class="ep-card og-section" id="coordonnees" aria-labelledby="titre-coordonnees">
                <h2 class="ep-h3" id="titre-coordonnees">{{ __('portail.organization.contact.title') }}</h2>
                @if ($can['can_edit_contact'])
                    @php
                        $mine = old('formulaire') === 'contact';
                    @endphp
                    <p class="ep-sm">{{ __('portail.organization.contact.text') }}</p>
                    <form method="post" action="{{ route('app.organization.contact', $organization) }}" class="dc-form" novalidate data-once>
                        @csrf @method('put')
                        <input type="hidden" name="formulaire" value="contact">
                        <div class="ep-form og-form">
                            <x-portail.field name="address" bag="contact" :old="$mine" :label="$contact['address']" :value="$organization->address" full maxlength="255" autocomplete="street-address" />
                            <x-portail.field name="city" bag="contact" :old="$mine" :label="$contact['city']" :value="$organization->city" maxlength="255" autocomplete="address-level2" />
                            <x-portail.field name="phone" type="tel" bag="contact" :old="$mine" :label="$contact['phone']" :value="$organization->phone" required maxlength="30" placeholder="+225" autocomplete="tel" />
                            <x-portail.field name="email" type="email" bag="contact" :old="$mine" :label="$contact['email']" :value="$organization->email" :help="__('portail.organization.contact.email_help')" required full maxlength="255" autocomplete="email" />
                        </div>
                        <x-portail.pill type="submit" icon="arrow" class="og-submit">{{ __('portail.organization.contact.save') }}</x-portail.pill>
                    </form>
                @else
                    <dl class="dc-dl og-dl">
                        @foreach ($contact as $field => $label)
                            <dt>{{ $label }}</dt><dd @class(['dc-none' => blank($organization->$field)])>{{ $organization->$field ?: __('portail.bsc.empty_value') }}</dd>
                        @endforeach
                    </dl>
                    <p class="ep-sm">{{ __('portail.organization.contact.'.($role->canSubmit() ? 'suspended' : 'member')) }}</p>
                @endif
            </section>

            <section class="ep-card og-section" id="pieces" aria-labelledby="titre-pieces">
                <h2 class="ep-h3" id="titre-pieces">{{ __('portail.organization.documents.title') }}</h2>
                @if ($documents === null)
                    <p class="ep-sm">{{ __('portail.organization.documents.member') }}</p>
                @else
                    @include('portail.app.organization.documents')
                @endif
            </section>

            <section class="ep-card og-section" id="membres" aria-labelledby="titre-membres">
                <h2 class="ep-h3" id="titre-membres">{{ __('portail.organization.members.title') }}</h2>
                @if ($members === null)
                    <p class="ep-sm">{{ __('portail.organization.members.member') }}</p>
                @else
                    @include('portail.app.organization.members')
                @endif
            </section>
        </div>

        <div class="dc-aside">
            <section class="ep-card" aria-labelledby="mon-role">
                <h2 class="ep-h4" id="mon-role">{{ __('portail.organization.role') }}</h2>
                <span><x-portail.status-badge :label="$role->label()" color="info" /></span>
                <p class="ep-sm">{{ __('portail.organization.roles')[$role->value] }}</p>
                @if ($isLastOwner)
                    <p class="ep-sm">{{ __('portail.organization.leave.last_owner') }}</p>
                @elseif ($can['can_leave'])
                    <x-portail.disclosure :label="__('portail.organization.leave.title')" danger id="quitter">
                        <p class="ep-sm">{{ $others->isEmpty() ? __('portail.organization.leave.text_last') : __('portail.organization.leave.text', ['next' => $others->first()->legal_name]) }}</p>
                        <form method="post" action="{{ route('app.organization.leave', $organization) }}" data-once>
                            @csrf
                            <x-portail.pill variant="line" type="submit" small>{{ __('portail.organization.leave.confirm') }}</x-portail.pill>
                        </form>
                    </x-portail.disclosure>
                @endif
            </section>
            <div class="ep-dark">
                <h2 class="ep-num-label">{{ __('portail.nav.help') }}</h2>
                <p class="ep-sm">{{ __('portail.organization.help_text') }}</p>
                <a href="{{ route('help') }}" class="ep-go">{{ __('portail.help.contact') }}</a>
            </div>
        </div>
    </div>
@endsection
