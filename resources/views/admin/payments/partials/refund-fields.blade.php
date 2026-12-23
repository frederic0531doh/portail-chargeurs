{{-- Référence du virement, dans la modale du remboursement (le motif est le champ `reason` de la modale). --}}
@php
    $failed = old('_action') === $action->key && $errors->has('transfer_reference');
    $id = 'action-'.$action->key.'-reference';
@endphp
<div class="flex flex-col gap-1">
    <label for="{{ $id }}" class="font-medium">Référence du virement <span class="text-sm font-normal">(obligatoire, lue par le chargeur)</span></label>
    <input id="{{ $id }}" name="transfer_reference" maxlength="100" required value="{{ old('_action') === $action->key ? old('transfer_reference') : '' }}"
        @class(['input w-full', 'input-error' => $failed]) @if ($failed) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
    @if ($failed)<p id="{{ $id }}-error" class="text-error">{{ $errors->first('transfer_reference') }}</p>@endif
</div>
