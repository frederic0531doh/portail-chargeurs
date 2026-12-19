{{-- Démonstration des composants du portail, environnement local uniquement. --}}
@extends('layouts.portail-public', ['title' => 'Composants'])

@section('content')
<div class="ep-wrap" style="padding-top: 48px; padding-bottom: 96px; display: flex; flex-direction: column; gap: 56px" lang="fr">
    <x-portail.page-title demo title="Composants du portail" eyebrow="Local uniquement" text="Motifs répétés de la maquette, à réutiliser dans les écrans." />

    <section>
        <x-portail.section-head eyebrow="01 — section-head" title="Titre de section," accent="fin en couleur." lead="Surtitre numéroté, titre et chapô." />
        <div class="ep-dark"><x-portail.section-head dark eyebrow="02 — section-head dark" title="Sur fond bleu nuit," accent="même motif." style="margin: 0" /></div>
    </section>

    <section class="ep-grid">
        <h2 class="ep-h3">pill</h2>
        <div class="ep-chips">
            <x-portail.pill href="#" icon="arrow">dark (orange)</x-portail.pill>
            <x-portail.pill variant="blue">blue</x-portail.pill>
            <x-portail.pill variant="line">line</x-portail.pill>
            <x-portail.pill variant="line" small icon="external">line small</x-portail.pill>
            <x-portail.pill disabled>désactivé</x-portail.pill>
        </div>
        <div class="ep-dark" style="flex-direction: row"><x-portail.pill variant="white">white</x-portail.pill><x-portail.pill variant="ghost">ghost</x-portail.pill></div>
    </section>

    <section class="ep-grid">
        <h2 class="ep-h3">status-badge</h2>
        <div class="ep-chips">@foreach (['ok' => 'Validé', 'wait' => 'Pièce manquante', 'info' => 'En traitement', 'draft' => 'Brouillon'] as $color => $label)<x-portail.status-badge :color="$color" :label="$label" />@endforeach</div>
    </section>

    <section class="ep-grid">
        <h2 class="ep-h3">service-card</h2>
        <div class="ep-grid ep-g4">@foreach (array_slice($services, 0, 4) as $service)<x-portail.service-card :service="$service" />@endforeach</div>
    </section>

    <section class="ep-grid">
        <h2 class="ep-h3">kpi</h2>
        <div class="ep-grid ep-g4"><x-portail.kpi href="#" label="BSC en traitement" value="3" note="Dont 1 en attente de pièce" /><x-portail.kpi label="Distance parcourue ce mois-ci" value="8 420" unit="km" note="Tous convois confondus" /></div>
    </section>

    <section class="ep-grid">
        <h2 class="ep-h3">steps</h2>
        <x-portail.steps :steps="__('portail.bsc_steps')" :current="2" label="Étapes de la demande de BSC" />
    </section>

    <section class="ep-grid" x-data="portailTabs('bsc')">
        <h2 class="ep-h3">tabs et tab-panel</h2>
        <div><x-portail.tabs label="Document" active="bsc" :tabs="['bsc' => 'BSC en ligne', 'dut' => 'DUT en ligne']" /></div>
        <x-portail.tab-panel name="bsc" active class="ep-panel">Panneau BSC</x-portail.tab-panel>
        <x-portail.tab-panel name="dut" class="ep-panel">Panneau DUT</x-portail.tab-panel>
    </section>

    <section class="ep-grid">
        <h2 class="ep-h3">accordion</h2>
        <x-portail.accordion :items="[
            ['question' => 'Puis-je faire ma demande sans compte ?', 'answer' => 'Non. Les informations sont en libre accès, mais la demande, le paiement et le suivi du BSC se font depuis votre espace chargeur.'],
            ['question' => 'Quel est le coût du BSC ?', 'answer' => '[Tarif à préciser par l’OIC]'],
        ]" />
    </section>

    <section class="ep-grid">
        <h2 class="ep-h3">field</h2>
        <div class="ep-card"><div class="ep-form">
            <x-portail.field name="demo_nature" label="Nature de la marchandise" required full />
            <x-portail.field name="demo_packaging" type="select" label="Conditionnement" :options="['container_40' => 'Conteneur 40’', 'container_20' => 'Conteneur 20’']" />
            <x-portail.field name="demo_departure" type="date" label="Date de départ" />
            <x-portail.field name="demo_containers" type="textarea" label="Numéros de conteneurs" help="Un numéro par ligne." full />
            <x-portail.field name="demo_off" label="Champ désactivé" disabled />
        </div></div>
    </section>

    <section class="ep-grid">
        <h2 class="ep-h3">data-table</h2>
        <div class="ep-card" style="padding: 24px"><x-portail.data-table caption="Dossiers récents" :columns="['Référence' => '25%', 'Objet' => '45%', 'Statut' => '30%']">@foreach ($rows as $row)<tr><td class="ref">{{ $row['reference'] }}</td><td>{{ $row['subject'] }}</td><td><x-portail.status-badge :label="$row['label']" :color="$row['color']" /></td></tr>@endforeach</x-portail.data-table></div>
    </section>

    <section class="ep-grid">
        <h2 class="ep-h3">empty-state et messages</h2>
        <div class="ep-card"><x-portail.empty-state title="Aucun dossier" text="Vos demandes apparaîtront ici."><x-portail.pill variant="line" small>Créer une demande</x-portail.pill></x-portail.empty-state></div>
        @foreach (['ok' => 'Votre demande est enregistrée.', 'info' => 'Information.', 'wait' => 'Attention.', 'error' => 'Une erreur est survenue.'] as $tone => $message)<p class="flash flash--{{ $tone }}">{{ $message }}</p>@endforeach
    </section>
</div>
@endsection
