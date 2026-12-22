@extends('layouts.admin', ['title' => 'Fiches services', 'breadcrumbs' => [['label' => 'Fiches services']]])

@php
    use App\Support\Admin\ServiceSheet;

    $plural = fn (int $count, string $one, string $many) => $count.' '.($count > 1 ? $many : $one);
@endphp

@section('content')
    <x-admin.page-header eyebrow="Contenus" title="Fiches services"
        subtitle="Les 12 services de l’OIC, dans l’ordre de l’accueil et du menu du portail. Un texte entre crochets reste à fournir par l’OIC." />

    @can('reorder', App\Models\Service::class)
        @include('admin.services.partials.order-form', [
            'id' => 'ordre-des-fiches',
            'title' => 'Modifier l’ordre d’affichage',
            'help' => 'Ordre de l’accueil et du menu du portail, pour les 12 fiches, publiées ou masquées. Déplacez les fiches avec Monter et Descendre, puis enregistrez.',
            'submit' => 'Enregistrer l’ordre',
            'action' => route('admin.services.reorder'),
            'items' => $order->map(fn ($service) => ['uuid' => $service->uuid, 'label' => $service->title_fr, 'detail' => $service->code])->values()->all(),
        ])
    @endcan

    <x-admin.data-table id="fiches" caption="Fiches services" :rows="$services"
        :empty="$filtered ? 'Aucune fiche ne correspond à ces critères.' : 'Aucune fiche service enregistrée.'"
        :columns="['position' => ['label' => 'Ordre', 'class' => 'w-px'], 'title' => 'Fiche', 'category' => 'Catégorie', 'published' => 'Publication', 'content' => 'Contenu', 'fr' => 'À compléter (français)', 'en' => 'Anglais']">
        <x-slot:filters>
            <x-admin.form-field name="categorie" type="select" label="Catégorie" :value="$category?->value" :options="$categories" placeholder="Toutes" />
            <x-admin.form-field name="publication" type="select" label="Publication" :value="$publication" :options="$publications" placeholder="Toutes" />
        </x-slot:filters>
        @foreach ($services as $service)
            @php($pendingFr = ServiceSheet::pending($service, 'fr'))
            @php($pendingEn = ServiceSheet::pending($service, 'en'))
            <tr>
                <td class="tabular-nums">{{ $service->position ?? '—' }}</td>
                <th scope="row" class="min-w-56 break-words">
                    <a class="link link-hover font-semibold" href="{{ route('admin.services.show', $service) }}">{{ $service->title_fr }}</a>
                    <span class="block text-sm font-normal text-base-content/70">{{ $service->code }} · /services/{{ $service->slug }}</span>
                </th>
                <td class="whitespace-nowrap">{{ $service->category->label() }}</td>
                <td>
                    @if ($service->is_published)
                        <span class="badge badge-success badge-sm whitespace-nowrap">Publiée</span>
                    @else
                        <span class="badge badge-ghost badge-sm whitespace-nowrap">Masquée</span>
                    @endif
                </td>
                <td class="text-sm">
                    {{ $plural($service->steps_count, 'étape', 'étapes') }} · {{ $plural($service->requirements_count, 'pièce', 'pièces') }}<br>
                    {{ $plural($service->faqs_count, 'question', 'questions') }} · {{ $plural($service->documents_count, 'document', 'documents') }}
                </td>
                <td class="text-sm">
                    @if ($pendingFr === [])
                        <span class="badge badge-success badge-outline badge-sm">Complète</span>
                    @else
                        {{ implode(', ', $pendingFr) }}
                    @endif
                </td>
                <td>
                    @if ($pendingEn === [])
                        <span class="badge badge-success badge-outline badge-sm whitespace-nowrap">Traduite</span>
                    @else
                        <span class="badge badge-warning badge-outline badge-sm whitespace-nowrap" title="{{ implode(', ', $pendingEn) }}">{{ $plural(count($pendingEn), 'rubrique', 'rubriques') }} à traduire</span>
                    @endif
                </td>
            </tr>
        @endforeach
    </x-admin.data-table>
@endsection
