{{--
    Champs de l'émission et du renouvellement, dans la modale (`action` : RecordAction). `withNumber` : numéro à saisir
    (émission) ; `proposed` : échéance proposée si la durée de validité est connue, sinon null ; `earliest` : premier jour admis.
--}}
@php
    $id = 'action-'.$action->key;
    $failed = old('_action') === $action->key && $errors->any();
    $old = fn (string $name, ?string $default = null) => $failed ? (is_string(old($name)) ? old($name) : '') : $default;
    $numberError = $failed ? $errors->first('number') : null;
    $expiryError = $failed ? $errors->first('expires_on') : null;
@endphp
<div class="flex flex-col gap-4">
    @if ($withNumber)
        <div class="flex flex-col gap-1">
            <label for="{{ $id }}-number" class="font-medium">Numéro de la carte <span class="text-sm font-normal">(obligatoire)</span></label>
            <input id="{{ $id }}-number" name="number" type="text" maxlength="50" autocomplete="off" spellcheck="false" required value="{{ $old('number') }}"
                @class(['input w-full', 'input-error' => $numberError]) aria-describedby="{{ $id }}-number-help{{ $numberError ? ' '.$id.'-number-error' : '' }}" @if ($numberError) aria-invalid="true" @endif>
            <p id="{{ $id }}-number-help" class="text-sm text-base-content/70">Numéro attribué par l’OIC, 50 caractères au plus. Format [à fournir] : aucun numéro n’est calculé. Il ne changera plus, même au renouvellement.</p>
            @if ($numberError)<p id="{{ $id }}-number-error" class="text-error">{{ $numberError }}</p>@endif
        </div>
    @endif
    <div class="flex flex-col gap-1">
        <label for="{{ $id }}-expiry" class="font-medium">Date d’échéance @if ($proposed === null)<span class="text-sm font-normal">(obligatoire)</span>@endif</label>
        <input id="{{ $id }}-expiry" name="expires_on" type="date" min="{{ $earliest->format('Y-m-d') }}" max="{{ $earliest->addYears(10)->format('Y-m-d') }}"
            value="{{ $old('expires_on', $proposed?->format('Y-m-d')) }}" @required($proposed === null)
            @class(['input w-full', 'input-error' => $expiryError]) aria-describedby="{{ $id }}-expiry-help{{ $expiryError ? ' '.$id.'-expiry-error' : '' }}" @if ($expiryError) aria-invalid="true" @endif>
        <p id="{{ $id }}-expiry-help" class="text-sm text-base-content/70">
            @if ($proposed)
                Proposée selon la durée de validité de {{ $months }} mois ; modifiable.
            @else
                Durée de validité [à fournir] par l’OIC : saisissez l’échéance.
            @endif
            Le {{ $earliest->format('d/m/Y') }} au plus tôt. La carte est valable jusqu’à la fin de ce jour, heure d’Abidjan.
        </p>
        @if ($expiryError)<p id="{{ $id }}-expiry-error" class="text-error">{{ $expiryError }}</p>@endif
    </div>
</div>
