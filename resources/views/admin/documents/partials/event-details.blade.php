{{-- Détail d'une entrée du journal d'un document (DocumentEvent). `services` : fiches par `slug`. --}}
@php
    use App\Enums\DocumentKind;
    use App\Support\Admin\DocumentEvent;
    use App\Support\Admin\DocumentSheet;
    use App\Support\Admin\ServiceSheet;

    $changes = $event->changes ?? [];
    $kindLabel = fn ($value) => $value ? (DocumentKind::tryFrom((string) $value)?->label() ?? $value) : 'non renseigné';
    $serviceLabel = fn ($slug) => $slug === null ? 'aucune fiche' : ($services[$slug]->code ?? $slug);
    $fileLabel = fn ($file) => is_array($file) && ($file['mime_type'] ?? $file['size'] ?? null) !== null
        ? DocumentSheet::formatOfType($file['mime_type'] ?? null).(isset($file['size']) ? ', '.ServiceSheet::size((int) $file['size']) : '')
        : 'aucun fichier';
@endphp
@switch($event->action)
    @case(DocumentEvent::Created->value)
        <p class="mt-1 text-sm">{{ $kindLabel($changes['kind'] ?? null) }} · {{ DocumentSheet::formatOfType($changes['mime_type'] ?? null) }}@isset($changes['size']), {{ ServiceSheet::size((int) $changes['size']) }}@endisset · {{ $serviceLabel($changes['service'] ?? null) }}</p>
        @break
    @case(DocumentEvent::Updated->value)
        @if (! empty($changes['fields']))
            <p class="mt-1 text-sm">Champs modifiés : {{ collect($changes['fields'])->map(fn ($field) => DocumentSheet::FIELDS[$field] ?? $field)->join(', ') }}</p>
        @endif
        @if (array_key_exists('kind', $changes['after'] ?? []))
            <p class="text-sm">Type : {{ $kindLabel($changes['before']['kind'] ?? null) }} → {{ $kindLabel($changes['after']['kind']) }}</p>
        @endif
        @if (array_key_exists('service', $changes['after'] ?? []))
            <p class="text-sm">Fiche : {{ $serviceLabel($changes['before']['service'] ?? null) }} → {{ $serviceLabel($changes['after']['service']) }}</p>
        @endif
        @break
    @case(DocumentEvent::FileReplaced->value)
        <p class="mt-1 text-sm">{{ $fileLabel($changes['before'] ?? null) }} → {{ $fileLabel($changes['after'] ?? null) }}</p>
        @break
@endswitch
