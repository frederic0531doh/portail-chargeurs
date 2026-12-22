{{-- Confirmation d'une escorte : montant facultatif et équipe. --}}
@include('admin.field.partials.confirm-fields')
@php
    $id = 'action-'.$action->key;
    $failed = old('_action') === $action->key && $errors->any();
    $old = fn (string $name) => $failed && is_string(old($name)) ? old($name) : '';
    $teamError = $failed ? $errors->first('team_label') : null;
@endphp
<div class="flex flex-col gap-1">
    <label for="{{ $id }}-team" class="font-medium">Équipe d’escorte <span class="text-sm font-normal">(facultatif, modifiable ensuite)</span></label>
    <input id="{{ $id }}-team" name="team_label" type="text" maxlength="255" autocomplete="off" value="{{ $old('team_label') }}"
        @class(['input w-full', 'input-error' => $teamError]) @if ($teamError) aria-invalid="true" aria-describedby="{{ $id }}-team-error" @endif>
    @if ($teamError)<p id="{{ $id }}-team-error" class="text-error">{{ $teamError }}</p>@endif
</div>

