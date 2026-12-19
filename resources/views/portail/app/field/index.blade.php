{{-- PROVISOIRE : formulaire par type à intégrer d'après App-ServicesTerrain.dc.html (/portail-page Terrain). --}}
@extends('layouts.portail-app', ['active' => $types[$type], 'title' => __('portail.field_tabs.'.$type)])

@section('content')
    <x-portail.page-title demo :eyebrow="__('portail.footer.field')" :title="__('portail.app.field')">
        <x-portail.tabs :label="__('portail.footer.field')" :active="$type" :tabs="collect($types)->map(fn ($icon, $key) => ['label' => __('portail.field_tabs.'.$key), 'href' => route('app.field.index', $key)])->all()" />
    </x-portail.page-title>
    <div class="ep-card"><x-portail.empty-state :icon="$types[$type]" :title="__('portail.app.form_soon')" :text="__('portail.draft_text')" /></div>
    <section class="ep-card" style="padding: 24px; gap: 14px">
        <h2 class="ep-h3">{{ __('portail.app.history') }}</h2>
        <x-portail.data-table min-width="760px" :caption="__('portail.app.history')" :columns="[__('portail.table.reference'), __('portail.table.service'), __('portail.table.subject'), __('portail.table.wanted'), __('portail.table.status')]">
            @foreach ($requests as $item)
                <tr lang="fr"><td class="ref">{{ $item['reference'] }}</td><td><span class="pt-sig">{{ $item['code'] }}</span></td><td>{{ $item['subject'] }}</td><td>{{ $item['date'] }}</td><td><x-portail.status-badge :label="$item['label']" :color="$item['color']" /></td></tr>
            @endforeach
        </x-portail.data-table>
    </section>
@endsection
