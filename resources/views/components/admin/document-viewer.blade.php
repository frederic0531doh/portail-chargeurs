{{-- Pièces d'un dossier avec aperçu PDF ou image. `attachments` : liste de App\Support\Admin\Attachment (liens signés). Slot : messages au-dessus de la liste. --}}
@props(['attachments', 'title' => 'Pièces'])
<x-admin.panel :title="$title" {{ $attributes }}>
    {{ $slot }}
    @if (! $attachments)
        <x-admin.empty-state title="Aucune pièce jointe." icon="file" />
    @else
        <div x-data="{ url: null, type: null, name: '' }" class="flex flex-col gap-4">
            <ul class="divide-y divide-base-300">
                @foreach ($attachments as $attachment)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div class="min-w-0 flex-1 basis-56">
                            <p class="font-medium">{{ $attachment->label }}</p>
                            <p class="truncate text-sm text-base-content/70" title="{{ $attachment->name }}">{{ $attachment->name }}</p>
                            @if ($attachment->comment)
                                <p class="text-sm break-words">Commentaire : {{ $attachment->comment }}</p>
                            @endif
                            @if ($attachment->note)
                                <p class="text-sm text-base-content/70">{{ $attachment->note }}</p>
                            @endif
                        </div>
                        @if ($attachment->status)
                            <x-admin.status-badge :status="$attachment->status" />
                        @endif
                        <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ $attachment->label }}">
                            @if ($attachment->preview())
                                <button type="button" class="btn btn-sm" aria-label="Aperçu : {{ $attachment->label }}"
                                    x-on:click="url = @js($attachment->url); type = @js($attachment->preview()); name = @js($attachment->label)">Aperçu</button>
                            @endif
                            <a class="btn btn-sm btn-ghost" href="{{ $attachment->url }}" target="_blank" rel="noopener" aria-label="Ouvrir {{ $attachment->label }} dans un nouvel onglet"><x-admin.icon name="{{ $attachment->preview() ? 'external' : 'download' }}" class="size-4" /></a>
                            <x-admin.action-buttons :actions="$attachment->actions" size="sm" />
                        </div>
                    </li>
                @endforeach
            </ul>
            <div x-show="url" x-cloak class="flex flex-col gap-2">
                <div class="flex items-center justify-between gap-2">
                    <p class="font-medium" role="status" x-text="'Aperçu : ' + name"></p>
                    <button type="button" class="btn btn-sm btn-ghost" x-on:click="url = null">Fermer l’aperçu</button>
                </div>
                <template x-if="url && type === 'pdf'"><iframe x-bind:src="url" x-bind:title="name" class="h-[70vh] w-full rounded-box border border-base-300 bg-base-200"></iframe></template>
                <template x-if="url && type === 'image'"><img x-bind:src="url" x-bind:alt="name" class="max-h-[70vh] self-center rounded-box border border-base-300 object-contain"></template>
            </div>
            <p class="text-sm text-base-content/70">Les liens expirent après {{ \App\Support\Admin\Attachment::LINK_MINUTES }} minutes : rechargez la page si un aperçu ne s’ouvre plus.</p>
        </div>
    @endif
</x-admin.panel>
