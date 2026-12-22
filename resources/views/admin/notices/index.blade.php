@extends('layouts.admin', ['title' => 'Avis et informations', 'breadcrumbs' => [['label' => 'Avis et informations']]])

@php
    use App\Support\Admin\NoticeState;
    use App\Support\DisplayDate;

    $date = fn ($value) => DisplayDate::format($value, 'DD/MM/YYYY HH:mm');
@endphp

@section('content')
    <x-admin.page-header eyebrow="Contenus" title="Avis et informations"
        subtitle="Avis datés de l’accueil du portail et de l’application mobile, du plus récent au plus ancien. Un avis est créé non publié.">
        @can('create', App\Models\Notice::class)
            <a class="btn btn-accent font-bold" href="{{ route('admin.notices.create') }}"><x-admin.icon name="plus" class="size-4" />Nouvel avis</a>
        @endcan
    </x-admin.page-header>

    <x-admin.queue-tabs :statuses="NoticeState::cases()" :counts="$counts" :current="$state?->value" />

    <x-admin.data-table id="avis" caption="Avis et informations" :rows="$notices" search="Rechercher un titre"
        :empty="$filtered ? 'Aucun avis ne correspond à ces critères.' : 'Aucun avis enregistré.'"
        :columns="['title' => 'Avis', 'kind' => 'Type', 'state' => 'Statut', 'date' => 'Date affichée', 'period' => 'Validité', 'push' => 'Notification push', 'en' => 'Anglais']">
        <x-slot:filters>
            <x-admin.form-field name="type" type="select" label="Type" :value="$kind?->value" :options="$kinds" placeholder="Tous" />
        </x-slot:filters>
        @foreach ($notices as $notice)
            <tr>
                <th scope="row" class="min-w-56 break-words">
                    <a class="link link-hover font-semibold" href="{{ route('admin.notices.show', $notice) }}">{{ $notice->title_fr }}</a>
                </th>
                <td class="whitespace-nowrap">{{ $notice->kind->label() }}</td>
                <td><x-admin.status-badge :status="NoticeState::of($notice)" /></td>
                <td class="whitespace-nowrap tabular-nums">{{ $date($notice->displayedAt()) ?? '—' }}</td>
                <td class="text-sm tabular-nums">
                    @if ($notice->starts_at || $notice->ends_at)
                        Du {{ $date($notice->starts_at) ?? 'la publication' }}<br>au {{ $date($notice->ends_at) ?? 'sans fin' }}
                    @else
                        <span class="text-base-content/70">Sans limite</span>
                    @endif
                </td>
                <td class="text-sm">
                    @if ($notice->push_sent_at)
                        <span class="badge badge-success badge-outline badge-sm whitespace-nowrap">Envoyé</span>
                        <span class="block tabular-nums">{{ $date($notice->push_sent_at) }} · {{ number_format((int) $notice->push_recipients, 0, ',', "\u{202F}") }} {{ $notice->push_recipients > 1 ? 'destinataires' : 'destinataire' }}</span>
                    @else
                        <span class="text-base-content/70">Non envoyé</span>
                    @endif
                </td>
                <td>
                    @if (blank($notice->title_en) || blank($notice->body_en))
                        <span class="badge badge-warning badge-outline badge-sm whitespace-nowrap">À fournir</span>
                    @else
                        <span class="badge badge-success badge-outline badge-sm whitespace-nowrap">Traduit</span>
                    @endif
                </td>
            </tr>
        @endforeach
    </x-admin.data-table>
@endsection
