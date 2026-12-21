{{-- Pourquoi la création de convois est fermée à cette personne (OrganizationPolicy::submit). Rien si elle est permise. --}}
@php
    use App\Enums\VerificationStatus;

    $reason = auth()->user()->can('submit', $organization) ? null : match ($organization->verification_status) {
        VerificationStatus::Suspended => 'suspended',
        VerificationStatus::Rejected => 'rejected',
        VerificationStatus::Verified => 'role',
        default => 'pending',
    };
@endphp
@if ($reason)
    <p class="flash" role="status">{{ __('portail.convoys.notices.'.$reason) }}@if ($reason !== 'role') <a href="{{ route('app.organization') }}">{{ __('portail.dashboard.organization_links.statut') }}</a>@endif</p>
@endif
