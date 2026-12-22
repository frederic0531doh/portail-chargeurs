{{-- Résumé d'une demande dans une liste : parc, marchandise, déclaration ou trajet. `field` : FieldRequest. --}}
@php
    use App\Enums\FieldRequestType;

    $details = $field->details ?? [];
    $summary = match ($field->type) {
        FieldRequestType::Parking => trim(($field->chosenParking()?->name ?? 'Parc non choisi').(isset($details['trucks_count']) ? ' · '.$details['trucks_count'].' camion(s)' : '')),
        FieldRequestType::BondedWarehouse => $details['goods'] ?? 'Marchandise non renseignée',
        FieldRequestType::Transit => isset($details['declaration_number']) ? 'Déclaration '.$details['declaration_number'] : 'Déclaration non renseignée',
        FieldRequestType::Escort => ($details['from'] ?? '?').' → '.($details['to'] ?? '?'),
    };
@endphp
<span class="block text-sm font-normal break-words text-base-content/70">{{ $summary }}</span>
