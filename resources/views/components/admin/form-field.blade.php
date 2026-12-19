{{--
    Champ avec libellé, aide et erreur. `type` : type HTML, `textarea`, `select` (avec `options`) ou `toggle`.
    Les autres attributs vont au champ. `bag` : sac d'erreurs, si ce n'est pas celui par défaut.
--}}
@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null, 'options' => [], 'placeholder' => null, 'required' => false, 'bag' => 'default', 'id' => null])
@php
    $key = str_replace(['[', ']'], ['.', ''], $name);
    $id ??= 'champ-'.str_replace('.', '-', $key);
    $error = $errors->getBag($bag)->first($key);
    // Un mot de passe ou un code à usage unique n'est jamais réaffiché.
    $secret = in_array($type, ['password', 'file'], true) || $attributes->get('autocomplete') === 'one-time-code';
    $current = $secret ? null : old($key, $value instanceof \BackedEnum ? $value->value : $value);
    $described = trim(($hint ? "$id-aide " : '').($error ? "$id-erreur" : ''));
    $aria = $attributes->merge(array_filter(['aria-describedby' => $described, 'aria-invalid' => $error ? 'true' : null]));
@endphp
<div class="flex min-w-40 flex-col gap-1">
    @if ($type === 'toggle')
        <input type="hidden" name="{{ $name }}" value="0">
        <label class="flex items-center gap-3 font-medium">
            <input type="checkbox" id="{{ $id }}" name="{{ $name }}" value="1" @checked($current) {{ $aria->class(['toggle toggle-primary']) }}>{{ $label }}
        </label>
    @else
        <label for="{{ $id }}" class="font-medium">{{ $label }}@if ($required) <span class="text-sm font-normal text-base-content/70">(obligatoire)</span>@endif</label>
        @if ($type === 'textarea')
            <textarea id="{{ $id }}" name="{{ $name }}" @required($required) placeholder="{{ $placeholder }}" {{ $aria->merge(['rows' => 4])->class(['textarea w-full', 'textarea-error' => $error]) }}>{{ $current }}</textarea>
        @elseif ($type === 'select')
            <select id="{{ $id }}" name="{{ $name }}" @required($required) {{ $aria->class(['select w-full', 'select-error' => $error]) }}>
                @if ($placeholder !== null)<option value="">{{ $placeholder }}</option>@endif
                @foreach ($options as $optionValue => $optionLabel)
                    <option value="{{ $optionValue }}" @selected((string) $current === (string) $optionValue)>{{ $optionLabel }}</option>
                @endforeach
            </select>
        @else
            <input type="{{ $type }}" id="{{ $id }}" name="{{ $name }}" @if ($current !== null) value="{{ $current }}" @endif @required($required) placeholder="{{ $placeholder }}" {{ $aria->class(['input w-full', 'input-error' => $error]) }}>
        @endif
    @endif
    @if ($hint)<p id="{{ $id }}-aide" class="text-sm text-base-content/70">{{ $hint }}</p>@endif
    @if ($error)<p id="{{ $id }}-erreur" class="text-sm text-error">{{ $error }}</p>@endif
</div>
