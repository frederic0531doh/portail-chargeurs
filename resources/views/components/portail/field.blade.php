{{--
    Champ de formulaire : libellé, champ, aide, erreur reliée par aria-describedby, valeur old() conservée.
    Après un envoi refusé, le premier champ en erreur reçoit le focus. `mark` : faux pour ne pas afficher l'astérisque.
    `bag` : sac d'erreurs, quand la page a plusieurs formulaires. `old` : faux pour ignorer la saisie d'un autre formulaire.
    type : text, email, tel, date, number, password, file, select (avec `options` [valeur => libellé]) ou textarea.
--}}
@props(['name', 'label', 'type' => 'text', 'id' => null, 'value' => null, 'options' => [], 'help' => null, 'required' => false, 'full' => false, 'mark' => true, 'bag' => 'default', 'old' => true])
@php
    $id ??= 'f-'.\Illuminate\Support\Str::slug($name);
    $key = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $messages = isset($errors) ? $errors->getBag($bag) : null;
    // Une liste (un élément par ligne) a ses erreurs sous « champ.0 », « champ.1 »…
    $error = $messages?->first($key) ?: implode(' ', array_unique(\Illuminate\Support\Arr::flatten($messages?->get($key.'.*') ?? [])));
    $firstKey = $messages?->keys()[0] ?? '';
    // Un mot de passe ou un fichier n'est jamais réaffiché.
    $current = in_array($type, ['password', 'file'], true) ? null : ($old ? old($key, $value) : $value);
    $current = is_array($current) ? null : $current;
    $control = $attributes->merge([
        'id' => $id,
        'name' => $name,
        'class' => 'ep-in',
        'required' => $required,
        'autofocus' => $error && ($firstKey === $key || str_starts_with($firstKey, $key.'.')),
        'aria-invalid' => $error ? 'true' : null,
        'aria-describedby' => trim(($help ? "$id-aide " : '').($error ? "$id-erreur" : '')) ?: null,
    ]);
@endphp
<div @class(['ep-field', 'full' => $full])>
    <label for="{{ $id }}">{{ $label }}@if ($required && $mark) <span class="req" aria-hidden="true">*</span><span class="sr-only"> ({{ __('portail.required') }})</span>@endif</label>
    @if ($type === 'select')
        <select {{ $control }}>
            @foreach ($options as $optionValue => $optionLabel)
                <option value="{{ $optionValue }}" @selected((string) $optionValue === (string) $current)>{{ $optionLabel }}</option>
            @endforeach
        </select>
    @elseif ($type === 'textarea')
        <textarea {{ $control }}>{{ $current }}</textarea>
    @else
        <input type="{{ $type }}" @if ($current !== null) value="{{ $current }}" @endif {{ $control }}>
    @endif
    @if ($help)<span class="ep-xs" id="{{ $id }}-aide">{{ $help }}</span>@endif
    @if ($error)<p class="ep-err" id="{{ $id }}-erreur">{{ $error }}</p>@endif
</div>
