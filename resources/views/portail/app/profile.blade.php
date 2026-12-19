{{-- Sans source dans la maquette : mêmes éléments que App-Documents.dc.html. Envois traités par Fortify (UpdateProfile, ChangePassword). --}}
@php
    use Laravel\Fortify\Fortify;

    $user = auth()->user();
    $organization = $user->currentOrganization();
    $role = $user->organizationRole($organization);
    $done = [Fortify::PROFILE_INFORMATION_UPDATED => 'saved', Fortify::PASSWORD_UPDATED => 'password_saved'][session('status')] ?? null;
@endphp
@extends('layouts.portail-app', ['active' => '', 'title' => __('portail.app.profile')])

@section('content')
    <x-portail.page-title :eyebrow="__('portail.app.account')" :title="__('portail.app.profile')">@include('portail.app.account-tabs', ['tab' => 'profile'])</x-portail.page-title>

    @if ($done)<p class="flash flash--ok" role="status">{{ __('portail.profile.'.$done) }}</p>@endif

    <div class="dc-columns">
        <div class="dc-main dc-stack">
            <section class="ep-card" aria-labelledby="coordonnees">
                <h2 class="ep-h3" id="coordonnees">{{ __('portail.profile.details') }}</h2>
                <dl class="dc-dl og-dl"><dt>{{ __('portail.auth.identifier') }}</dt><dd>{{ $user->email }}</dd></dl>
                <p class="ep-sm">{{ __('portail.profile.email_locked') }} <a href="{{ route('help') }}">{{ __('portail.help.contact') }}</a></p>
                <form method="post" action="{{ route('user-profile-information.update') }}" class="dc-form" novalidate data-once>
                    @csrf @method('put')
                    <div class="ep-form og-form">
                        <x-portail.field name="name" bag="updateProfileInformation" :label="__('portail.profile.name')" :value="$user->name" required maxlength="255" autocomplete="name" />
                        <x-portail.field name="phone" type="tel" bag="updateProfileInformation" :label="__('portail.auth.phone')" :value="$user->phone" required maxlength="30" placeholder="+225" autocomplete="tel" />
                        <x-portail.field name="locale" type="select" bag="updateProfileInformation" :label="__('portail.profile.locale')" :value="$user->locale" :options="Arr::only(__('portail.profile.locales'), config('portail.locales'))" :help="__('portail.profile.locale_help')" required full />
                    </div>
                    <x-portail.pill type="submit" icon="arrow" class="og-submit">{{ __('portail.profile.save') }}</x-portail.pill>
                </form>
            </section>

            <section class="ep-card" aria-labelledby="mot-de-passe">
                <h2 class="ep-h3" id="mot-de-passe">{{ __('portail.profile.password') }}</h2>
                <p class="ep-sm">{{ __('portail.profile.password_text') }}</p>
                <form method="post" action="{{ route('user-password.update') }}" class="dc-form" novalidate data-once>
                    @csrf @method('put')
                    {{-- Aide les gestionnaires de mots de passe à reconnaître le compte. --}}
                    <input type="text" name="username" value="{{ $user->email }}" autocomplete="username" hidden readonly>
                    <div class="ep-form og-form">
                        <x-portail.field name="current_password" type="password" bag="updatePassword" :label="__('portail.auth.correct_password')" required full autocomplete="current-password" />
                        <x-portail.field name="password" type="password" bag="updatePassword" :label="__('portail.auth.new_password')" :help="__('portail.auth.password_rule', ['min' => config('portail.auth.password_min_length')])" required autocomplete="new-password" />
                        <x-portail.field name="password_confirmation" type="password" bag="updatePassword" :label="__('portail.auth.password_confirmation')" required autocomplete="new-password" />
                    </div>
                    <x-portail.pill type="submit" icon="arrow" class="og-submit">{{ __('portail.profile.password_save') }}</x-portail.pill>
                </form>
            </section>
        </div>

        <aside class="dc-aside" aria-label="{{ __('portail.app.organization') }}">
            <section class="ep-card" aria-labelledby="ma-structure">
                <h2 class="ep-h4 og-break" id="ma-structure">{{ $organization->legal_name }}</h2>
                <span><x-portail.status-badge :status="$organization->verification_status" /></span>
                <dl class="dc-dl"><dt>{{ __('portail.organization.role') }}</dt><dd>{{ $role->label() }}</dd></dl>
                <p class="ep-sm">{{ __('portail.organization.roles')[$role->value] }}</p>
                <a href="{{ route('app.organization') }}" class="ep-go">{{ __('portail.organization.open') }}</a>
            </section>
        </aside>
    </div>
@endsection
