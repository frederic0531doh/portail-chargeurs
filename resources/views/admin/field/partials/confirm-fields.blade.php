{{-- Confirmation d'une demande (`action` : RecordAction) : montant facultatif. Aucun montant n'est proposé. --}}
@php
    $id = 'action-'.$action->key;
    $failed = old('_action') === $action->key && $errors->any();
    $old = fn (string $name) => $failed && is_string(old($name)) ? old($name) : '';
    $amountError = $failed ? $errors->first('amount_xof') : null;
    $teamError = $failed ? $errors->first('team_label') : null;
@endphp
<div class="flex flex-col gap-1">
    <label for="{{ $id }}-amount" class="font-medium">Montant à payer, en FCFA <span class="text-sm font-normal">(facultatif)</span></label>
    <input id="{{ $id }}-amount" name="amount_xof" type="text" inputmode="numeric" autocomplete="off" maxlength="20" value="{{ $old('amount_xof') }}"
        aria-describedby="{{ $id }}-amount-help{{ $amountError ? ' '.$id.'-amount-error' : '' }}"
        @class(['input w-full', 'input-error' => $amountError]) @if ($amountError) aria-invalid="true" @endif>
    <p id="{{ $id }}-amount-help" class="text-sm text-base-content/70">Montant entier, par exemple 25 000. Laissez vide : rien n’est à payer en ligne. Le montant ne pourra plus être corrigé.</p>
    @if ($amountError)<p id="{{ $id }}-amount-error" class="text-error">{{ $amountError }}</p>@endif
</div>
