{{-- Envoi de fichier. Le formulaire doit porter enctype="multipart/form-data". `current` : nom du fichier déjà enregistré. --}}
@props(['name', 'label', 'accept' => '.pdf,.jpg,.jpeg,.png', 'hint' => null, 'current' => null, 'required' => false])
@php
    $id = 'fichier-'.$name;
    $error = $errors->first($name);
    $described = trim(($hint || $current ? "$id-aide " : '').($error ? "$id-erreur" : ''));
@endphp
<div class="flex flex-col gap-1">
    <label for="{{ $id }}" class="font-medium">{{ $label }}@if ($required) <span class="text-sm font-normal text-base-content/70">(obligatoire)</span>@endif</label>
    <input type="file" id="{{ $id }}" name="{{ $name }}" accept="{{ $accept }}" @required($required) @if ($described) aria-describedby="{{ $described }}" @endif @if ($error) aria-invalid="true" @endif
        {{ $attributes->class(['file-input w-full', 'file-input-error' => $error]) }}>
    @if ($hint || $current)
        <p id="{{ $id }}-aide" class="text-sm text-base-content/70">{{ $hint }} @if ($current)Fichier actuel : {{ $current }}.@endif</p>
    @endif
    @if ($error)<p id="{{ $id }}-erreur" class="text-sm text-error">{{ $error }}</p>@endif
</div>
