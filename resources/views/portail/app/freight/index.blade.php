{{-- PROVISOIRE : filtres et publication à intégrer d'après App-BourseFret.dc.html (/portail-page "Bourse de Fret"). --}}
@extends('layouts.portail-app', ['active' => 'fret', 'title' => __('portail.app.freight')])

@section('content')
    <x-portail.page-title demo :eyebrow="__('portail.footer.online')" :title="__('portail.app.freight')" :text="__('portail.app.freight_text')">
        <x-portail.tabs :label="__('portail.app.freight')" :active="$tab" :tabs="collect($tabs)->mapWithKeys(fn ($key) => [$key => ['label' => __('portail.freight_tabs.'.$key), 'href' => route('app.freight.index', ['onglet' => $key])]])->all()" />
    </x-portail.page-title>
    <x-portail.draft-notice />
    <section class="ep-card" style="padding: 24px">
        <x-portail.data-table :caption="__('portail.freight_tabs.'.$tab)" :columns="[__('portail.table.route'), __('portail.table.goods'), __('portail.table.weight'), __('portail.table.date'), __('portail.table.status')]">
            @foreach ($rows as $row)
                <tr lang="fr"><td class="ref">{{ $row['route'] }}</td><td>{{ $row['goods'] }}</td><td>{{ $row['weight'] }}</td><td>{{ $row['date'] }}</td><td><x-portail.status-badge :label="$row['label']" :color="$row['color']" /></td></tr>
            @endforeach
        </x-portail.data-table>
    </section>
@endsection
