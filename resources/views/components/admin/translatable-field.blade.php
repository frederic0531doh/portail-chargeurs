{{-- Champ en deux langues (colonnes *_fr et *_en). `model` : contenu à modifier, ou null à la création. --}}
@props(['field', 'label', 'model' => null, 'type' => 'text', 'required' => false])
@php($initial = $errors->has($field.'_en') && ! $errors->has($field.'_fr') ? 'en' : 'fr')
<fieldset x-data="{ lang: '{{ $initial }}' }" class="flex flex-col gap-2">
    <legend class="sr-only">{{ $label }}</legend>
    <div class="join" role="group" aria-label="Langue de saisie : {{ $label }}">
        @foreach (['fr' => 'Français', 'en' => 'Anglais'] as $locale => $language)
            <button type="button" class="btn btn-sm join-item" x-bind:class="lang === '{{ $locale }}' && 'btn-primary'" x-bind:aria-pressed="lang === '{{ $locale }}'" x-on:click="lang = '{{ $locale }}'">
                {{ $language }}@if ($errors->has($field.'_'.$locale))<span class="status status-error" aria-hidden="true"></span><span class="sr-only"> (erreur)</span>@endif
            </button>
        @endforeach
    </div>
    @foreach (['fr' => 'français', 'en' => 'anglais'] as $locale => $language)
        <div x-show="lang === '{{ $locale }}'" @if ($locale !== $initial) x-cloak @endif>
            {{-- Pas d'attribut « required » : un champ masqué bloquerait l'envoi sans message. Le serveur contrôle. --}}
            <x-admin.form-field :name="$field.'_'.$locale" :label="$label.' ('.$language.($required && $locale === 'fr' ? ', obligatoire' : '').')'" :type="$type" :value="$model?->getAttribute($field.'_'.$locale)" lang="{{ $locale }}" {{ $attributes }} />
        </div>
    @endforeach
</fieldset>
