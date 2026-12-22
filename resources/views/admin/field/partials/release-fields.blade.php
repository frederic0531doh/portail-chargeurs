{{-- Sortie fractionnée d'un lot (`action` : RecordAction, `lot` : WarehouseLot). --}}
@php
    use App\Support\Admin\FieldQueue;

    $id = 'action-'.$action->key;
    $failed = old('_action') === $action->key && $errors->any();
    $old = fn (string $name) => $failed && is_string(old($name)) ? old($name) : '';
    $remaining = fn (string $measure, string $unit) => $lot->{$measure} === null ? 'inconnu'
        : FieldQueue::measure(max(0, (float) $lot->{$measure} - $lot->releasedTotal($measure)), $unit);
@endphp
<p class="text-sm">Reste en entrepôt : {{ $remaining('weight_t', 't') }} ; {{ $remaining('volume_m3', 'm³') }}.</p>
<div class="grid gap-4 sm:grid-cols-2">
    @foreach (['weight_t' => 'Poids sorti (t)', 'volume_m3' => 'Volume sorti (m³)'] as $name => $label)
        @php($error = $failed ? $errors->first($name) : null)
        <div class="flex flex-col gap-1">
            <label for="{{ $id }}-{{ $name }}" class="font-medium">{{ $label }}</label>
            <input id="{{ $id }}-{{ $name }}" name="{{ $name }}" type="text" inputmode="decimal" autocomplete="off" maxlength="20" value="{{ $old($name) }}"
                @class(['input w-full', 'input-error' => $error]) @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-{{ $name }}-error" @endif>
            @if ($error)<p id="{{ $id }}-{{ $name }}-error" class="text-error">{{ $error }}</p>@endif
        </div>
    @endforeach
</div>
@php($referenceError = $failed ? $errors->first('reference') : null)
<div class="flex flex-col gap-1">
    <label for="{{ $id }}-reference" class="font-medium">N° de la déclaration de sortie <span class="text-sm font-normal">(facultatif)</span></label>
    <input id="{{ $id }}-reference" name="reference" type="text" maxlength="50" autocomplete="off" value="{{ $old('reference') }}"
        @class(['input w-full', 'input-error' => $referenceError]) @if ($referenceError) aria-invalid="true" aria-describedby="{{ $id }}-reference-error" @endif>
    @if ($referenceError)<p id="{{ $id }}-reference-error" class="text-error">{{ $referenceError }}</p>@endif
</div>
<label class="flex items-start gap-3 rounded-field border border-base-300 p-3">
    <input type="checkbox" class="checkbox checkbox-primary mt-0.5" name="final" value="1" @checked($failed && old('final'))>
    <span>Dernière sortie : le lot est entièrement sorti. <span class="block text-sm text-base-content/70">Automatique quand tout le poids ou tout le volume connu est sorti.</span></span>
</label>
