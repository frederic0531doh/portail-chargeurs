{{-- Rapport de fin de mission (`action` : RecordAction), lu par l'OIC seulement. --}}
@php
    $id = 'action-'.$action->key.'-report';
    $failed = old('_action') === $action->key && $errors->has('report');
@endphp
<div class="flex flex-col gap-1">
    <label for="{{ $id }}" class="font-medium">Rapport de mission <span class="text-sm font-normal">(facultatif, interne à l’OIC)</span></label>
    <textarea id="{{ $id }}" name="report" rows="5" maxlength="5000" @class(['textarea w-full', 'textarea-error' => $failed])
        @if ($failed) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>{{ old('_action') === $action->key ? old('report') : '' }}</textarea>
    @if ($failed)<p id="{{ $id }}-error" class="text-error">{{ $errors->first('report') }}</p>@endif
</div>
