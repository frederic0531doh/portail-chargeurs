{{-- Choix de l'agent de l'assistance, dans la modale d'assignation. `agents` : uuid => nom. --}}
@php
    $failed = old('_action') === $action->key && $errors->has('agent');
    $id = 'action-'.$action->key.'-agent';
@endphp
<div class="flex flex-col gap-1">
    <label for="{{ $id }}" class="font-medium">Agent de l’assistance <span class="text-sm font-normal">(obligatoire)</span></label>
    <select id="{{ $id }}" name="agent" required @class(['select w-full', 'select-error' => $failed]) @if ($failed) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
        <option value="">Choisir un agent</option>
        @foreach ($agents as $uuid => $name)
            <option value="{{ $uuid }}" @selected($failed && old('agent') === $uuid)>{{ $name }}</option>
        @endforeach
    </select>
    <p class="text-sm text-base-content/70">Agents actifs ayant le rôle « Assistance » ou « Super administrateur ».</p>
    @if ($failed)<p id="{{ $id }}-error" class="text-error">{{ $errors->first('agent') }}</p>@endif
</div>
