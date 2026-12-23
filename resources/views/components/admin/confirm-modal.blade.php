{{--
    Modale de confirmation, avec motif facultatif (champ `reason`), avertissement et champs cachés (`fields`). Ouverture : data-dialog-open="<id>".
    Elle se rouvre seule, avec son message, quand le motif envoyé est refusé.
--}}
@props(['id', 'title', 'action', 'submit' => 'Confirmer', 'style' => 'primary', 'reason' => false, 'reasonHint' => 'communiqué au chargeur', 'reasonHelp' => null, 'warning' => null, 'fields' => [], 'keyName' => null, 'method' => 'post', 'dismiss' => 'Annuler', 'reasonMax' => 2000])
@php
    $keyName ??= $id;
    $failed = old('_action') === $keyName && $errors->any();
    $described = trim(($reasonHelp ? "$id-help " : '').($failed && $errors->has('reason') ? "$id-error" : ''));
    $styles = ['primary' => 'btn-primary', 'success' => 'btn-success', 'warning' => 'btn-warning', 'error' => 'btn-error', 'neutral' => 'btn-neutral'];
@endphp
<dialog id="{{ $id }}" class="modal" aria-labelledby="{{ $id }}-title" @if ($failed) data-dialog-auto @endif>
    <div class="modal-box text-left">
        <h3 id="{{ $id }}-title" class="text-xl font-semibold">{{ $title }}</h3>
        <form method="post" action="{{ $action }}" class="mt-4 flex flex-col gap-4" data-once>
            @csrf
            @if (strtolower($method) !== 'post') @method($method) @endif
            <input type="hidden" name="_action" value="{{ $keyName }}">
            @foreach ($fields as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            @if ($warning)
                <div class="alert alert-warning" role="note"><span class="font-medium">{{ $warning }}</span></div>
            @endif
            @if (trim($slot) !== '')
                <div class="flex flex-col gap-4">{{ $slot }}</div>
            @endif
            @if ($reason)
                <div class="flex flex-col gap-1">
                    <label for="{{ $id }}-reason" class="font-medium">Motif <span class="text-sm font-normal">(obligatoire, {{ $reasonHint }})</span></label>
                    <textarea id="{{ $id }}-reason" name="reason" rows="4" maxlength="{{ $reasonMax }}" required
                        @class(['textarea w-full', 'textarea-error' => $failed && $errors->has('reason')])
                        @if ($described) aria-describedby="{{ $described }}" @endif @if ($failed && $errors->has('reason')) aria-invalid="true" @endif>{{ $failed ? old('reason') : '' }}</textarea>
                    @if ($reasonHelp)
                        <p id="{{ $id }}-help" class="text-sm text-base-content/70">{{ $reasonHelp }}</p>
                    @endif
                    @if ($failed && $errors->has('reason'))
                        <p id="{{ $id }}-error" class="text-error">{{ $errors->first('reason') }}</p>
                    @endif
                </div>
            @endif
            <div class="modal-action flex-wrap">
                <button type="button" class="btn btn-ghost" data-dialog-close>{{ $dismiss }}</button>
                <button class="btn {{ $styles[$style] ?? 'btn-primary' }}">{{ $submit }}</button>
            </div>
        </form>
    </div>
    <form method="dialog" class="modal-backdrop"><button tabindex="-1">Fermer</button></form>
</dialog>
