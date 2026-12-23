{{--
    Envoi de fichier. Le formulaire doit porter enctype="multipart/form-data". `current` : nom du fichier déjà enregistré.
    `error` : message à afficher à la place de celui du sac d'erreurs. `max-bytes` : taille au-delà de laquelle le
    navigateur refuse le fichier avant l'envoi (resources/js/admin.js), le serveur contrôlant de toute façon.
--}}
@props(['name', 'label', 'accept' => '.pdf,.jpg,.jpeg,.png', 'hint' => null, 'current' => null, 'required' => false, 'error' => null, 'maxBytes' => null])
@php
    $id = 'fichier-'.$name;
    $error ??= $errors->first($name);
    $described = trim(($hint || $current ? "$id-aide " : '').($error ? "$id-erreur" : ''));
@endphp
<div class="flex flex-col gap-1">
    <label for="{{ $id }}" class="font-medium">{{ $label }}@if ($required) <span class="text-sm font-normal text-base-content/70">(obligatoire)</span>@endif</label>
    <input type="file" id="{{ $id }}" name="{{ $name }}" accept="{{ $accept }}" @required($required) @if ($described) aria-describedby="{{ $described }}" @endif @if ($error) aria-invalid="true" @endif
        @if ($maxBytes) data-max-bytes="{{ $maxBytes }}" data-too-large="Ce fichier dépasse la taille acceptée ({{ App\Support\Admin\UploadLimit::label((int) $maxBytes) }} au plus) : choisissez un fichier plus léger." @endif
        {{ $attributes->class(['file-input w-full', 'file-input-error' => $error]) }}>
    @if ($hint || $current)
        <p id="{{ $id }}-aide" class="text-sm text-base-content/70">{{ $hint }} @if ($current)Fichier actuel : {{ $current }}.@endif</p>
    @endif
    @if ($error)<p id="{{ $id }}-erreur" class="text-sm text-error">{{ $error }}</p>@endif
</div>
