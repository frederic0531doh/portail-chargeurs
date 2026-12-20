{{--
    Cases à cocher d'un même champ, envoyées en liste (`name[]`).
    - options : valeur => ['label' => …, 'hint' => …] ; values : valeurs cochées
    - locked : valeur => raison ; la case reste cochée et envoyée, sans pouvoir être décochée
--}}
@props(['name', 'label', 'options', 'values' => [], 'locked' => [], 'hint' => null, 'required' => false])
@php
    $id = 'champ-'.$name;
    $error = $errors->first($name) ?: $errors->first($name.'.*');
    // Après un envoi refusé, une liste absente veut dire « rien de coché ».
    $checked = session()->hasOldInput() ? array_filter((array) old($name, []), is_string(...)) : $values;
    $described = trim(($hint ? "$id-aide " : '').($error ? "$id-erreur" : ''));
@endphp
<fieldset {{ $attributes->class(['flex min-w-0 flex-col gap-3']) }} @if ($described) aria-describedby="{{ $described }}" @endif>
    <legend class="font-medium">{{ $label }}@if ($required) <span class="text-sm font-normal text-base-content/70">(obligatoire)</span>@endif</legend>
    @if ($hint)<p id="{{ $id }}-aide" class="text-sm text-base-content/70">{{ $hint }}</p>@endif
    @if ($error)<p id="{{ $id }}-erreur" class="text-sm text-error" role="alert">{{ $error }}</p>@endif
    <div class="grid gap-2 sm:grid-cols-2">
        @foreach ($options as $value => $option)
            @php($reason = $locked[$value] ?? null)
            <label @class(['flex min-w-0 items-start gap-3 rounded-field border border-base-300 p-3 has-checked:border-primary', 'cursor-pointer hover:bg-base-200' => ! $reason])>
                @if ($reason)<input type="hidden" name="{{ $name }}[]" value="{{ $value }}">@endif
                <input type="checkbox" class="checkbox checkbox-primary mt-0.5 shrink-0" name="{{ $name }}[]" value="{{ $value }}"
                    @checked($reason || in_array((string) $value, $checked, true)) @disabled($reason) @if ($error) aria-invalid="true" @endif>
                <span class="min-w-0">
                    <span class="block font-medium">{{ $option['label'] }}</span>
                    @if ($option['hint'] ?? null)<span class="block text-sm text-base-content/70">{{ $option['hint'] }}</span>@endif
                    @if ($reason)<span class="mt-1 block text-sm">{{ $reason }}</span>@endif
                </span>
            </label>
        @endforeach
    </div>
</fieldset>
