{{-- Structures de la personne ; un envoi par structure (OrganizationController::activate). Sans JavaScript. --}}
@props(['organizations', 'current'])
<ul {{ $attributes->class('os-list') }}>
    @foreach ($organizations as $choice)
        @php
            $details = $choice->membership->role->label().($choice->isVerified() ? '' : ' · '.$choice->verification_status->label());
        @endphp
        <li>
            @if ($choice->is($current))
                <div class="os-item on" aria-current="true"><b>{{ $choice->legal_name }}</b><span>{{ $details }} · {{ __('portail.organization.switch.active') }}</span></div>
            @else
                <form method="post" action="{{ route('app.organization.activate', $choice) }}" data-once>
                    @csrf
                    <button type="submit" class="os-item"><b><span class="sr-only">{{ __('portail.organization.switch.show') }} </span>{{ $choice->legal_name }}</b><span>{{ $details }}</span></button>
                </form>
            @endif
        </li>
    @endforeach
</ul>
