@php
    use App\Support\Admin\IndicatorSheet;
    use App\Support\Admin\UploadLimit;
    use App\Support\Observatory\IndicatorFields;

    $maxKb = (int) config('portail.observatory.import_max_kb');
    $optional = array_values(array_diff(IndicatorFields::FIELDS, IndicatorFields::REQUIRED));
    $summary = $preview?->summary();
    $replacements = $preview ? collect($preview->replacements())->keyBy('line') : collect();
    $tooLarge = UploadLimit::isTooLargeReturn(request());
@endphp
@extends('layouts.admin', ['title' => 'Import CSV des indicateurs', 'breadcrumbs' => [
    ['label' => 'Observatoire', 'url' => route('admin.observatory.index')],
    ['label' => 'Indicateurs', 'url' => route('admin.observatory.indicators.index')],
    ['label' => 'Import CSV'],
]])

@section('content')
    <x-admin.page-header eyebrow="Observatoire · Indicateurs" title="Import CSV"
        subtitle="En deux temps : le fichier est d’abord analysé, sans rien enregistrer ; vous enregistrez ensuite les lignes valides de l’aperçu.">
        <a class="btn btn-ghost" href="{{ route('admin.observatory.indicators.index') }}">Retour aux indicateurs</a>
    </x-admin.page-header>

    @include('admin.observatory.partials.nav', ['current' => 'import'])

    @if ($preview)
        <x-admin.panel title="Aperçu de « {{ $fileName }} »">
            @if ($preview->fileErrors !== [])
                <div class="alert alert-error items-start" role="alert">
                    <div>
                        <p class="font-semibold">Le fichier ne peut pas être importé :</p>
                        <ul class="list-disc ps-5">@foreach ($preview->fileErrors as $message)<li>{{ $message }}</li>@endforeach</ul>
                    </div>
                </div>
            @else
                <dl class="stats stats-vertical w-full border border-base-300 sm:stats-horizontal">
                    <div class="stat"><dt class="stat-title">Lignes valides</dt><dd class="stat-value text-2xl tabular-nums">{{ $summary['rows'] }}</dd></div>
                    <div class="stat"><dt class="stat-title">Créées</dt><dd class="stat-value text-2xl tabular-nums">{{ $summary['created'] }}</dd></div>
                    <div class="stat"><dt class="stat-title">Remplacées</dt><dd class="stat-value text-2xl tabular-nums">{{ $summary['replaced'] }}</dd></div>
                    <div class="stat"><dt class="stat-title">Lignes en erreur</dt><dd @class(['stat-value text-2xl tabular-nums', 'text-error' => $summary['errors'] > 0])>{{ $summary['errors'] }}</dd></div>
                </dl>
                <p class="text-sm text-base-content/70">
                    Encodage lu : {{ $summary['encoding'] ?? 'inconnu' }} · séparateur : « {{ $summary['delimiter'] ?? '?' }} ».
                    Les lignes en erreur ne seront pas enregistrées : corrigez-les dans le fichier et importez-le de nouveau si besoin.
                </p>
            @endif

            @if ($preview->errors !== [])
                <div class="overflow-x-auto">
                    <table class="table table-sm">
                        <caption class="text-left font-semibold text-error">Erreurs, par ligne du fichier (l’en-tête est la ligne 1)</caption>
                        <thead><tr><th scope="col">Ligne</th><th scope="col">Erreur</th></tr></thead>
                        <tbody>
                            @foreach ($preview->errors as $line => $messages)
                                <tr><th scope="row" class="tabular-nums">{{ $line }}</th><td>{{ implode(' ', $messages) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($replacements->isNotEmpty())
                <div class="overflow-x-auto">
                    <table class="table table-sm table-zebra">
                        <caption class="text-left font-semibold">Valeurs remplacées</caption>
                        <thead><tr><th scope="col">Ligne</th><th scope="col">Indicateur</th><th scope="col">Période</th><th scope="col" class="text-right">Avant</th><th scope="col" class="text-right">Après</th></tr></thead>
                        <tbody>
                            @foreach ($replacements as $row)
                                <tr>
                                    <th scope="row" class="tabular-nums">{{ $row['line'] }}</th>
                                    <td>{{ $row['label_fr'] }} <span class="text-sm text-base-content/70">({{ $row['mode'] }} · {{ $row['key'] }})</span></td>
                                    <td class="whitespace-nowrap">{{ IndicatorSheet::period($row['period']) }}</td>
                                    <td class="text-right tabular-nums">{{ IndicatorSheet::value($row['previous']) }}</td>
                                    <td class="text-right font-semibold tabular-nums">{{ IndicatorSheet::value($row['value']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($preview->rows !== [])
                <details class="collapse collapse-arrow border border-base-300" @if (count($preview->rows) <= 20) open @endif>
                    <summary class="collapse-title font-semibold">Lignes valides ({{ count($preview->rows) }})</summary>
                    <div class="collapse-content overflow-x-auto">
                        <table class="table table-sm table-zebra">
                            <thead><tr><th scope="col">Ligne</th><th scope="col">Mode</th><th scope="col">Clé</th><th scope="col">Libellé</th><th scope="col">Période</th><th scope="col" class="text-right">Valeur</th><th scope="col">Unité</th><th scope="col">Source</th></tr></thead>
                            <tbody>
                                @foreach ($preview->rows as $row)
                                    <tr>
                                        <th scope="row" class="tabular-nums">{{ $row['line'] }}</th>
                                        <td>{{ $row['mode'] }}</td>
                                        <td>{{ $row['key'] }}</td>
                                        <td>{{ $row['label_fr'] }}</td>
                                        <td class="whitespace-nowrap">{{ $row['period'] }}</td>
                                        <td class="text-right tabular-nums">{{ IndicatorSheet::value($row['value']) }}@if ($row['previous'] !== null) <span class="badge badge-warning badge-sm">remplace</span>@endif</td>
                                        <td>{{ $row['unit'] ?? '—' }}</td>
                                        <td>{{ $row['source'] ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            @endif

            <form method="post" action="{{ route('admin.observatory.indicators.apply') }}" class="flex flex-wrap items-center gap-3" data-once>
                @csrf
                <input type="hidden" name="token" value="{{ $preview->token }}">
                @if ($preview->canBeApplied())
                    <button class="btn btn-accent font-bold">Enregistrer {{ $summary['rows'] }} ligne{{ $summary['rows'] > 1 ? 's' : '' }}</button>
                    <span class="text-sm text-base-content/70">Aperçu valable {{ (int) config('portail.observatory.import_ttl_minutes') }} minutes, une seule fois.</span>
                @else
                    <button type="button" class="btn btn-disabled" disabled aria-describedby="import-indisponible">Enregistrer</button>
                    <span id="import-indisponible" class="text-sm">Aucune ligne valide à enregistrer.</span>
                @endif
            </form>
        </x-admin.panel>
    @endif

    <x-admin.panel :title="$preview ? 'Analyser un autre fichier' : 'Fichier à analyser'">
        <form method="post" action="{{ route('admin.observatory.indicators.preview') }}" enctype="multipart/form-data" class="flex flex-col gap-3" data-once>
            @csrf
            <x-admin.file-upload name="file" label="Fichier CSV" accept=".csv,.txt,text/csv" required
                :hint="'CSV, '.UploadLimit::label(UploadLimit::effectiveBytes($maxKb)).' et '.number_format((int) config('portail.observatory.import_max_rows'), 0, ',', "\u{202F}").' lignes au plus.'"
                :max-bytes="UploadLimit::effectiveBytes($maxKb)"
                :error="$tooLarge && ! $errors->has('file') ? UploadLimit::tooLargeMessage() : null" />
            <button class="btn btn-primary self-start">Analyser le fichier</button>
        </form>
    </x-admin.panel>

    <x-admin.panel title="Format attendu">
        <ul class="list-disc space-y-1 ps-5">
            <li>Première ligne : les noms des colonnes. Obligatoires : <code>{{ implode(';', IndicatorFields::REQUIRED) }}</code> ; facultatives : <code>{{ implode(', ', $optional) }}</code>. Ordre libre, majuscules ignorées, aucune autre colonne.</li>
            <li>Séparateur : point-virgule (<code>;</code>) ou virgule (<code>,</code>), lu sur la première ligne.</li>
            <li>Encodage : UTF-8, avec ou sans BOM ; sinon le fichier est lu comme Windows-1252 (enregistrement « CSV » d’Excel).</li>
            <li><code>mode</code> : <code>maritime</code>, <code>port</code> ou <code>road</code> (ou <code>portuaire</code>, <code>routier</code>).</li>
            <li><code>key</code> : lettres minuscules sans accent, chiffres et <code>_ . -</code> ; <code>period</code> : mois au format AAAA-MM.</li>
            <li><code>value</code> : nombre, 4 décimales au plus, virgule ou point décimal, espaces de milliers admis.</li>
            <li>Une valeur existante pour le même mode, la même clé et la même période est remplacée ; l’aperçu la montre avant l’enregistrement.</li>
        </ul>
        <p class="text-sm font-medium">Exemple d’en-tête (sans valeur : les données sont celles de l’OIC) :</p>
        <pre class="overflow-x-auto rounded-box bg-base-200 p-3 text-sm"><code>{{ implode(';', [...IndicatorFields::REQUIRED, ...$optional]) }}</code></pre>
    </x-admin.panel>
@endsection
