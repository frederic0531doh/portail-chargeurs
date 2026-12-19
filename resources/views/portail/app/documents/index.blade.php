{{-- PROVISOIRE : écran à intégrer d'après App-Documents.dc.html (/portail-page DUT). Liste des BSC : bsc-index. --}}
@extends('layouts.portail-app', ['active' => $doc, 'title' => __('portail.services.'.$doc)])

@section('content')
    <x-portail.page-title demo :eyebrow="__('portail.footer.online')" :title="__('portail.app.documents')">@include('portail.app.documents.tabs')</x-portail.page-title>
    <x-portail.draft-notice />
    <section class="ep-card" style="padding: 24px; gap: 14px">
        <div style="display: flex; flex-wrap: wrap; gap: 12px; justify-content: space-between; align-items: center">
            <h2 class="ep-h3">{{ __('portail.app.my_documents') }}</h2>
            <x-portail.pill :href="route('app.'.$doc.'.create')" icon="plus">{{ __('portail.app.new_'.$doc) }}</x-portail.pill>
        </div>
        <x-portail.data-table min-width="760px" :caption="__('portail.app.my_documents')" :columns="[__('portail.table.reference'), __('portail.table.type'), __('portail.table.route'), __('portail.table.created'), __('portail.table.status'), __('portail.table.action')]">
            @foreach ($documents as $document)
                <tr><td class="ref">{{ $document['reference'] }}</td><td><span class="pt-sig">{{ $document['code'] }}</span></td><td>{{ $document['route'] }}</td><td lang="fr">{{ $document['date'] }}</td><td lang="fr"><x-portail.status-badge :label="$document['label']" :color="$document['color']" /></td><td><a href="{{ route('app.'.$doc.'.show', $document['uuid']) }}">{{ __('portail.actions.view') }}<span class="sr-only"> {{ $document['reference'] }}</span></a></td></tr>
            @endforeach
        </x-portail.data-table>
    </section>
@endsection
