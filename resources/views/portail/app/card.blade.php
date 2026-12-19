{{-- PROVISOIRE : écran à intégrer d'après App-CarteChargeur.dc.html (/portail-page Carte). --}}
@extends('layouts.portail-app', ['active' => 'carte', 'title' => __('portail.services.carte')])

@section('content')
    <x-portail.page-title demo :eyebrow="__('portail.footer.support')" :title="__('portail.app.card')" />
    <x-portail.draft-notice />
    <section class="ep-dark" lang="fr">
        <span class="ep-num-label">Carte du chargeur</span>
        <p class="ep-h3">{{ $organization['legal_name'] }}</p>
        <p class="ep-sm">N° [000 000 000] · {{ $organization['profile'] }} · valide jusqu’au [date]</p>
    </section>
    <section class="ep-card" id="sysanev"><h2 class="ep-h3">{{ __('portail.services.sysanev') }}</h2><p class="ep-sm">{{ __('portail.app.soon') }}</p></section>
    <section class="ep-card" id="seminaires" style="padding: 24px; gap: 14px">
        <h2 class="ep-h3">{{ __('portail.services.form_long') }}</h2>
        <x-portail.data-table min-width="620px" :caption="__('portail.services.form_long')" :columns="[__('portail.table.session'), __('portail.table.date'), __('portail.table.place')]">
            @foreach ($seminars as $seminar)
                <tr lang="fr"><td>{{ $seminar['title'] }}</td><td>{{ $seminar['date'] }}</td><td>{{ $seminar['city'] }}</td></tr>
            @endforeach
        </x-portail.data-table>
    </section>
    <section class="ep-card" id="observatoire"><h2 class="ep-h3">{{ __('portail.services.otl_long') }}</h2><p class="ep-sm">{{ __('portail.app.soon') }}</p></section>
@endsection
