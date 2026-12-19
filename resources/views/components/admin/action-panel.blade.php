{{-- Décisions sur un dossier. `actions` : liste de App\Support\Admin\RecordAction, jamais un test de statut dans la vue. --}}
@props(['actions', 'title' => 'Actions', 'empty' => null])
@php($available = array_filter($actions, fn ($action) => $action->available))
<x-admin.panel :title="$title" {{ $attributes }}>
    @if ($available)
        <div class="flex flex-col gap-2"><x-admin.action-buttons :actions="$available" /></div>
    @else
        <p class="text-base-content/70">{{ $empty ?? 'Aucune action possible pour ce dossier avec vos droits.' }}</p>
    @endif
    {{ $slot }}
</x-admin.panel>
