{{-- Cible d'un envoi push déjà fait : tous, un profil ou une structure. --}}
@if ($notice->push_target === \App\Enums\NoticePushTarget::Profile)
    {{ $notice->push_target->label() }} : {{ $notice->push_target_profile?->label() ?? '—' }}
@elseif ($notice->push_target === \App\Enums\NoticePushTarget::Organization)
    {{ $notice->push_target->label() }} : {{ $notice->pushTargetOrganization?->legal_name ?? 'structure introuvable' }}
@else
    {{ $notice->push_target?->label() ?? '—' }}
@endif
