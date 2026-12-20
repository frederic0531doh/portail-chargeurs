{{-- Décision de frais, dans la modale de validation ou de correction (`action` : RecordAction). Rien n'est coché ni proposé. --}}
@php
    use App\Enums\BscFeeDecision;

    $id = 'action-'.$action->key;
    $failed = old('_action') === $action->key && $errors->any();
    $old = fn (string $name) => $failed && is_string(old($name)) ? old($name) : '';
    $decisionError = $failed ? $errors->first('fee_decision') : null;
    $amountError = $failed ? $errors->first('amount_xof') : null;
@endphp
<div x-data="feeDecision(@js($old('fee_decision')), @js($old('amount_xof')))" class="flex flex-col gap-4">
    <fieldset class="flex flex-col gap-2" @if ($decisionError) aria-describedby="{{ $id }}-decision-error" @endif>
        <legend class="mb-2 font-medium">Frais du dossier <span class="text-sm font-normal">(choix obligatoire)</span></legend>
        @foreach (BscFeeDecision::cases() as $decision)
            <label class="flex items-center gap-3 rounded-field border border-base-300 p-3">
                <input type="radio" class="radio radio-primary" name="fee_decision" value="{{ $decision->value }}" x-model="decision" autocomplete="off" required @checked($old('fee_decision') === $decision->value)>
                <span>{{ $decision->label() }}</span>
            </label>
        @endforeach
        @if ($decisionError)<p id="{{ $id }}-decision-error" class="text-error">{{ $decisionError }}</p>@endif
    </fieldset>
    <div class="flex flex-col gap-1" x-show="decision !== '{{ BscFeeDecision::Waived->value }}'">
        <label for="{{ $id }}-amount" class="font-medium">Montant à payer, en FCFA</label>
        <input id="{{ $id }}-amount" name="amount_xof" type="text" inputmode="numeric" autocomplete="off" maxlength="20" value="{{ $old('amount_xof') }}" x-model="amount"
            x-bind:disabled="decision === '{{ BscFeeDecision::Waived->value }}'" x-bind:required="decision === '{{ BscFeeDecision::Charged->value }}'"
            @class(['input w-full', 'input-error' => $amountError]) @if ($amountError) aria-invalid="true" aria-describedby="{{ $id }}-amount-error" @endif>
        @if ($amountError)<p id="{{ $id }}-amount-error" class="text-error">{{ $amountError }}</p>@endif
    </div>
    <div class="rounded-field bg-base-200 p-3" role="status" x-cloak>
        <p x-show="decision === ''">Choisissez un montant à payer, ou « sans frais ».</p>
        <p x-show="decision === '{{ BscFeeDecision::Charged->value }}' && !formatted">Saisissez un montant entier en francs CFA, sans décimale.</p>
        <p x-show="decision === '{{ BscFeeDecision::Charged->value }}' && formatted">Le chargeur devra payer <strong x-text="formatted"></strong>. Le BSC sera validé après son paiement.</p>
        <p x-show="decision === '{{ BscFeeDecision::Waived->value }}'"><strong>Sans frais :</strong> le BSC sera validé aussitôt. Cette décision ne pourra plus être corrigée.</p>
    </div>
</div>
