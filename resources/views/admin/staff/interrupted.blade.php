{{-- Envoi arrêté par la confirmation du mot de passe : rien n'a été fait (ReturnToAgentAfterPassword). --}}
@if (request()->boolean('interrompu') && $errors->isEmpty() && ! session()->hasAny(['success', 'info', 'error']))
    <div class="alert alert-warning" role="alert">
        <span class="font-medium">{{ $text ?? 'La demande précédente n’a pas été envoyée : votre mot de passe devait d’abord être confirmé. Vous pouvez la recommencer.' }}</span>
    </div>
@endif
