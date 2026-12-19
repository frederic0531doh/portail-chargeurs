{{-- Informations contrôlées. `resubmit` : correction d'une structure refusée ; sinon, changement d'une structure vérifiée, avec accord explicite. --}}
@php
    $bag = $errors->getBag('identity');
    $refused = $bag->has('reverification_accepted');
@endphp
<form method="post" action="{{ route('app.organization.'.($resubmit ? 'resubmit' : 'identity'), $organization) }}" class="dc-form" novalidate data-once>
    @csrf
    @unless ($resubmit) @method('put') @endunless
    <div class="ep-form">
        <x-portail.field name="legal_name" bag="identity" :label="__('portail.auth.legal_name')" :value="$organization->legal_name" required full maxlength="255" autocomplete="organization" />
        <x-portail.field name="profile" type="select" bag="identity" :label="__('portail.organization.identity.profile')" :value="$organization->profile->value" :options="\App\Enums\ShipperProfile::options()" required full />
        <x-portail.field name="ncc" bag="identity" :label="__('portail.auth.ncc')" :value="$organization->ncc" required maxlength="50" />
        <x-portail.field name="rccm" bag="identity" :label="__('portail.auth.rccm')" :value="$organization->rccm" required maxlength="100" />
    </div>
    @unless ($resubmit)
        <div class="ep-field">
            <div class="ep-check">
                <input id="f-reverification" name="reverification_accepted" type="checkbox" value="1" required aria-describedby="consequence{{ $refused ? ' f-reverification-erreur' : '' }}" @if ($refused) aria-invalid="true" @endif @if ($bag->keys() === ['reverification_accepted']) autofocus @endif>
                <label for="f-reverification">{{ __('portail.organization.identity.accept') }}</label>
            </div>
            @if ($refused)<p class="ep-err" id="f-reverification-erreur">{{ __('portail.organization.identity.accept_error') }}</p>@endif
        </div>
    @endunless
    <x-portail.pill type="submit" icon="arrow" class="og-submit">{{ __('portail.organization.identity.'.($resubmit ? 'resubmit' : 'save')) }}</x-portail.pill>
</form>
