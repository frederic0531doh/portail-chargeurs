{{-- Jours restants avant l'échéance (`days` : ShipperCard::daysLeft(), négatif après l'échéance). --}}
@if ($days === null)
    —
@elseif ($days > 1)
    {{ number_format($days, 0, ',', "\u{202F}") }} jours restants
@elseif ($days === 1)
    1 jour restant
@elseif ($days === 0)
    Expire ce soir
@else
    Échue depuis {{ number_format(-$days, 0, ',', "\u{202F}") }} {{ $days === -1 ? 'jour' : 'jours' }}
@endif
