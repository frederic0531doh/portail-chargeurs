{{--
    Champs de la carte au guichet, dans la modale (`action` : RecordAction). `organization` : structure fixée (champ
    caché de l'action), sinon `choices` (uuid => libellé) : structures vérifiées sans carte ou dont la demande a été refusée.
--}}
@php
    $id = 'action-'.$action->key;
    $failed = old('_action') === $action->key && $errors->any();
    $organizationError = $failed ? $errors->first('organization') : null;
@endphp
<div class="flex flex-col gap-4">
    @if ($organization)
        <p>Structure : <strong>{{ $organization->legal_name }}</strong>@if ($organization->ncc) (NCC {{ $organization->ncc }})@endif</p>
    @elseif ($choices === [])
        <div class="alert alert-info" role="note"><span>Aucune structure vérifiée n’est sans carte : toutes ont une carte ou une demande en cours.</span></div>
    @else
        <div class="flex flex-col gap-1">
            <label for="{{ $id }}-organization" class="font-medium">Structure <span class="text-sm font-normal">(obligatoire)</span></label>
            <select id="{{ $id }}-organization" name="organization" required @class(['select w-full', 'select-error' => $organizationError])
                aria-describedby="{{ $id }}-organization-help{{ $organizationError ? ' '.$id.'-organization-error' : '' }}" @if ($organizationError) aria-invalid="true" @endif>
                <option value="">Choisir une structure</option>
                @foreach ($choices as $uuid => $label)
                    <option value="{{ $uuid }}" @selected($failed && old('organization') === $uuid)>{{ $label }}</option>
                @endforeach
            </select>
            <p id="{{ $id }}-organization-help" class="text-sm text-base-content/70">
                Structures vérifiées sans carte, ou dont la demande a été refusée{{ count($choices) >= $limit ? ' ('.$limit.' premières par ordre alphabétique : sinon, ouvrez la fiche de la structure)' : '' }}.
            </p>
            @if ($organizationError)<p id="{{ $id }}-organization-error" class="text-error">{{ $organizationError }}</p>@endif
        </div>
    @endif
    @include('admin.cards.partials.issue-fields')
</div>
