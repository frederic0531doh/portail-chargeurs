{{--
    Champs cachés de tout formulaire qui crée un dossier ; la route porte le middleware CheckShownOrganization.
    - organization : structure affichée, jamais old() ;
    - cle : reconnaît un formulaire envoyé deux fois. Gardée après une erreur de saisie, neuve après un changement de
      structure : sinon l'envoi modifierait le dossier déjà créé dans l'ancienne.
--}}
@php
    $key = $errors->any() && ! $errors->has('organization') ? old('cle') : null;
@endphp
<input type="hidden" name="organization" value="{{ auth()->user()->currentOrganization()->uuid }}" autocomplete="off">
<input type="hidden" name="cle" value="{{ Str::isUuid($key) ? $key : Str::uuid() }}" autocomplete="off">
@error('organization')<p class="ep-err" role="alert">{{ $message }}</p>@enderror
