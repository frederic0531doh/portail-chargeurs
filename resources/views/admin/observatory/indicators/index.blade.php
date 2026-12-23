@extends('layouts.admin', ['title' => 'Indicateurs de l’Observatoire', 'breadcrumbs' => [['label' => 'Observatoire', 'url' => route('admin.observatory.index')], ['label' => 'Indicateurs']]])

@php
    use App\Support\Admin\IndicatorSheet;
    $canUpdate = auth()->user()->can('update', App\Models\Indicator::class);
    $canDelete = auth()->user()->can('delete', App\Models\Indicator::class);
@endphp

@section('content')
    <x-admin.page-header eyebrow="Observatoire" title="Indicateurs"
        subtitle="Une valeur par mode, indicateur et mois. Les valeurs sont saisies ou importées telles que fournies par l’OIC.">
        @can('import', App\Models\Indicator::class)
            <a class="btn btn-outline btn-primary" href="{{ route('admin.observatory.indicators.import') }}">Importer un fichier CSV</a>
        @endcan
        @can('create', App\Models\Indicator::class)
            <a class="btn btn-accent font-bold" href="{{ route('admin.observatory.indicators.create') }}"><x-admin.icon name="plus" class="size-4" />Nouvelle valeur</a>
        @endcan
    </x-admin.page-header>

    @include('admin.observatory.partials.nav', ['current' => 'indicators'])

    <x-admin.data-table id="indicateurs" caption="Valeurs des indicateurs" :rows="$indicators"
        :empty="$filtered ? 'Aucune valeur ne correspond à ces critères.' : 'Aucune valeur saisie.'"
        :columns="['label' => 'Indicateur', 'mode' => 'Mode', 'period' => 'Période', 'value' => ['label' => 'Valeur', 'class' => 'text-right'], 'source' => 'Source', 'actions' => 'Actions']">
        <x-slot:filters>
            <x-admin.form-field name="mode" type="select" label="Mode" :value="$mode?->value" :options="$modes" placeholder="Tous" />
            <x-admin.form-field name="indicateur" type="select" label="Indicateur" :value="$key" :options="$keys" placeholder="Tous" />
            <x-admin.form-field name="du" type="month" label="Du" :value="$from" />
            <x-admin.form-field name="au" type="month" label="Au" :value="$to" />
        </x-slot:filters>
        @foreach ($indicators as $indicator)
            <tr>
                <th scope="row" class="min-w-48 break-words">
                    {{ $indicator->label_fr }}
                    <span class="block text-sm font-normal text-base-content/70">{{ $indicator->key }}</span>
                </th>
                <td class="whitespace-nowrap">{{ $indicator->mode->label() }}</td>
                <td class="whitespace-nowrap">{{ IndicatorSheet::period($indicator->period) }}</td>
                <td class="whitespace-nowrap text-right tabular-nums">{{ IndicatorSheet::value($indicator->value) }}@if ($indicator->unit) <span class="text-base-content/70">{{ $indicator->unit }}</span>@endif</td>
                <td class="min-w-32 break-words text-sm">{{ $indicator->source ?? '—' }}</td>
                <td>
                    <div class="flex flex-wrap gap-2">
                        @if ($canUpdate)
                            <a class="btn btn-sm btn-outline" href="{{ route('admin.observatory.indicators.edit', $indicator) }}">Modifier</a>
                        @endif
                        @if ($canDelete)
                            <button type="button" class="btn btn-sm btn-ghost text-error" data-dialog-open="supprimer-{{ $indicator->uuid }}" aria-haspopup="dialog">Supprimer</button>
                            <x-admin.confirm-modal :id="'supprimer-'.$indicator->uuid" :title="'Supprimer la valeur « '.$indicator->label_fr.' », '.IndicatorSheet::period($indicator->period).' ?'"
                                :action="route('admin.observatory.indicators.destroy', $indicator)" method="delete" submit="Supprimer définitivement" style="error"
                                warning="La suppression est définitive : la valeur disparaît du portail et de l’application. Pour la retrouver, il faudra la saisir à nouveau.">
                                <p>Valeur : {{ IndicatorSheet::value($indicator->value) }} {{ $indicator->unit }}. Pour corriger une erreur, préférez « Modifier ».</p>
                            </x-admin.confirm-modal>
                        @endif
                    </div>
                </td>
            </tr>
        @endforeach
    </x-admin.data-table>
@endsection
