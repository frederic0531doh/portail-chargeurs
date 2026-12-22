@extends('layouts.admin', ['title' => 'Planning des escortes', 'breadcrumbs' => [['label' => 'Escorte', 'url' => route('admin.escort.index')], ['label' => 'Planning des missions']]])

@php
    use App\Enums\FieldRequestType;
    use App\Support\DisplayDate;

    $sunday = $monday->addDays(6);
    $title = 'Semaine du '.DisplayDate::format($monday, 'D MMMM').' au '.DisplayDate::format($sunday, 'D MMMM YYYY');
    $today = now(config('portail.timezone'))->format('Y-m-d');
@endphp

@section('content')
    <x-admin.page-header eyebrow="Escorte" title="Planning des missions" :subtitle="$title">
        <div class="join">
            <a class="btn join-item" href="{{ route('admin.escort.planning', ['semaine' => $monday->subWeek()->format('Y-m-d')]) }}"><span aria-hidden="true">‹</span> Semaine précédente</a>
            <a class="btn join-item" href="{{ route('admin.escort.planning') }}">Cette semaine</a>
            <a class="btn join-item" href="{{ route('admin.escort.planning', ['semaine' => $monday->addWeek()->format('Y-m-d')]) }}">Semaine suivante <span aria-hidden="true">›</span></a>
        </div>
    </x-admin.page-header>

    @include('admin.field.partials.nav', ['type' => FieldRequestType::Escort])

    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-7">
        @foreach ($days as $day)
            @php($key = $day->format('Y-m-d'))
            @php($list = $missions->get($key, collect()))
            <section @class(['rounded-box border bg-base-100 p-3', 'border-primary' => $key === $today, 'border-base-300' => $key !== $today]) aria-labelledby="jour-{{ $key }}">
                <h2 id="jour-{{ $key }}" class="mb-2 font-semibold capitalize">{{ DisplayDate::format($day, 'dddd D MMM') }}@if ($key === $today) <span class="badge badge-sm badge-primary">Aujourd’hui</span>@endif</h2>
                @if ($list->isEmpty())
                    <p class="text-sm text-base-content/60">Aucune mission</p>
                @else
                    <ul class="flex flex-col gap-2">
                        @foreach ($list as $mission)
                            @php($request = $mission->fieldRequest)
                            <li class="rounded-field border border-base-300 p-2 text-sm">
                                <p class="flex flex-wrap items-center justify-between gap-1">
                                    <span class="font-semibold tabular-nums">{{ DisplayDate::format($mission->departure_at, 'HH:mm') }}</span>
                                    <x-admin.status-badge :status="$mission->status" />
                                </p>
                                <p><x-admin.record-link :record="$request" /></p>
                                <p class="break-words">{{ $mission->route ? implode(' → ', $mission->route) : 'Trajet non renseigné' }}</p>
                                <p class="break-words text-base-content/70">{{ $request->organization->legal_name }}</p>
                                <p class="break-words">Équipe : {{ $mission->team_label ?? 'à affecter' }}</p>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endforeach
    </div>

    @if ($undated->isNotEmpty())
        <x-admin.panel title="Missions sans date de départ">
            <ul class="divide-y divide-base-300">
                @foreach ($undated as $mission)
                    <li class="py-2"><x-admin.record-link :record="$mission->fieldRequest" /> — {{ $mission->fieldRequest->organization->legal_name }}</li>
                @endforeach
            </ul>
        </x-admin.panel>
    @endif
@endsection
