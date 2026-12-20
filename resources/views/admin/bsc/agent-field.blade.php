{{-- Choix de l'instructeur, dans la modale d'attribution. `officers` : uuid => nom. --}}
@php
    $failed = old('_action') === $action->key && $errors->has('agent');
    $id = 'action-'.$action->key.'-agent';
@endphp
<div class="flex flex-col gap-1">
    <label for="{{ $id }}" class="font-medium">Agent instructeur <span class="text-sm font-normal">(obligatoire)</span></label>
    <select id="{{ $id }}" name="agent" required @class(['select w-full', 'select-error' => $failed]) @if ($failed) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
        <option value="">Choisir un agent</option>
        @foreach ($officers as $uuid => $name)
            <option value="{{ $uuid }}">{{ $name }}</option>
        @endforeach
    </select>
    @if ($failed)<p id="{{ $id }}-error" class="text-error">{{ $errors->first('agent') }}</p>@endif
</div>
