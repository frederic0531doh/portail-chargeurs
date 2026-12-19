{{-- Acceptation des conditions d'utilisation : inscription et invitation. `termsUrl` : adresse, ou null. --}}
@php
    [$beforeTerms, $afterTerms] = explode(':terms', __('portail.auth.terms'), 2);
@endphp
<div class="ep-field">
    {{-- [à fournir] : adresse des conditions d'utilisation (settings.links.terms). --}}
    <div class="ep-check">
        <input id="f-terms" name="terms_accepted" type="checkbox" value="1" required @checked(old('terms_accepted')) @if (($errors->keys()[0] ?? null) === 'terms_accepted') autofocus @endif @error('terms_accepted') aria-invalid="true" aria-describedby="f-terms-erreur" @enderror>
        <label for="f-terms">{{ $beforeTerms }}@if ($termsUrl)<a href="{{ $termsUrl }}" target="_blank" rel="noopener">{{ __('portail.auth.terms_link') }}<span class="sr-only"> ({{ __('portail.new_tab') }})</span></a>@else{{ __('portail.auth.terms_link') }} <span lang="fr">[à fournir]</span>@endif{{ $afterTerms }}</label>
    </div>
    @error('terms_accepted')<p class="ep-err" id="f-terms-erreur">{{ $message }}</p>@enderror
</div>
