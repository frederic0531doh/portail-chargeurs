{{-- Ce que la structure peut faire et ce qui l'attend : les droits viennent d'OrganizationPolicy. Rien si tout est permis. --}}
@props(['organization'])
@php
    // Refus et suspension ont leur message ; toute autre structure non vérifiée attend l'OIC.
    $decision = __('portail.dashboard.notices')[$organization->verification_status->value] ?? null;
    $user = auth()->user();
    $section = match (true) {
        $organization->verification_status === \App\Enums\VerificationStatus::Rejected && $user->can('resubmit', $organization) => 'informations',
        $organization->verification_status === \App\Enums\VerificationStatus::Pending && $user->can('manageDocuments', $organization) => 'pieces',
        default => 'statut',
    };
    $notice = $organization->isVerified() ? null : ($decision ?? __('portail.auth.organization_pending'));
@endphp
@if ($notice)
    <div class="db-notice" role="status">
        <p class="ep-h4">{{ $notice }}</p>
        @if (filled($organization->rejection_reason))
            @can('view', $organization)<p class="db-reason">{{ __('portail.dashboard.reason', ['reason' => $organization->rejection_reason]) }}</p>@endcan
        @endif
        <p>{{ $user->can('draft', $organization) ? __('portail.dashboard.can_draft') : __('portail.dashboard.cannot_draft') }}</p>
        <p><a href="{{ route('app.organization') }}#{{ $section }}">{{ __('portail.dashboard.organization_links')[$section] }}</a>@if ($decision) · <a href="{{ route('help') }}">{{ __('portail.help.contact') }}</a>@endif</p>
    </div>
@endif
@if ($user->can('draft', $organization) && $user->cannot('resubmit', $organization))
    <p class="flash">{{ __('portail.dashboard.member_only') }}</p>
@endif
