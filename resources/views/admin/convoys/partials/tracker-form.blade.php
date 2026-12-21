{{-- Champ du boîtier GPS dans la modale d'un véhicule (RecordAction `form`). Reçoit `action` et `vehicle`. --}}
@php
    $id = 'boitier-'.$vehicle->uuid;
    $failed = old('_action') === $action->key;
    $error = $failed ? $errors->first('tracker_id') : null;
    $value = $failed ? old('tracker_id') : $vehicle->tracker_id;
@endphp
<p>Véhicule <strong>{{ $vehicle->plate }}</strong> — {{ $vehicle->organization->legal_name }}</p>
<div class="flex flex-col gap-1">
    <label for="{{ $id }}" class="font-medium">Identifiant du boîtier</label>
    <input type="text" id="{{ $id }}" name="tracker_id" value="{{ $value }}" maxlength="100" autocomplete="off" spellcheck="false"
        aria-describedby="{{ $id }}-aide{{ $error ? ' '.$id.'-erreur' : '' }}" @if ($error) aria-invalid="true" @endif
        @class(['input w-full font-mono', 'input-error' => $error])>
    <p id="{{ $id }}-aide" class="text-sm text-base-content/70">Identifiant transmis par le prestataire de télématique. Laissez vide pour retirer le boîtier : les positions de ce véhicule ne seront plus reçues.</p>
    @if ($error)<p id="{{ $id }}-erreur" class="text-sm text-error">{{ $error }}</p>@endif
</div>
