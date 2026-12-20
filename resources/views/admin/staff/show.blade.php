@extends('layouts.admin', ['title' => $agent->name, 'breadcrumbs' => [['label' => 'Agents OIC', 'url' => route('admin.staff.index')], ['label' => $agent->name]]])

@section('content')
    @include('admin.staff.interrupted')

    <x-admin.record-layout eyebrow="Agent OIC" :title="$agent->name" :back="route('admin.staff.index')" back-label="Retour aux agents" aside-label="Accès de l’agent">
        <x-admin.panel title="Identité">
            <dl class="grid gap-3 sm:grid-cols-2">
                <div class="min-w-0 break-words"><dt class="text-sm text-base-content/70">E-mail</dt><dd>{{ $agent->email }}</dd></div>
                <div class="min-w-0 break-words"><dt class="text-sm text-base-content/70">Téléphone</dt><dd>{{ $agent->phone ?? 'Non renseigné' }}</dd></div>
                <div><dt class="text-sm text-base-content/70">Compte</dt><dd>@include('admin.staff.account-badge')</dd></div>
                <div><dt class="text-sm text-base-content/70">Double authentification</dt><dd><x-admin.status-badge :status="\App\Support\Admin\TwoFactorState::of($agent)" /></dd></div>
                <div><dt class="text-sm text-base-content/70">Créé le</dt><dd>{{ \App\Support\DisplayDate::format($agent->created_at, 'DD/MM/YYYY HH:mm') }}</dd></div>
                <div><dt class="text-sm text-base-content/70">Dernière connexion</dt><dd>{{ \App\Support\DisplayDate::format($agent->last_login_at, 'DD/MM/YYYY HH:mm') ?? 'Jamais' }}</dd></div>
            </dl>
            @if ($agent->isAwaitingActivation())
                <p class="text-sm text-base-content/70">L’agent n’a pas encore choisi son mot de passe. Un lien d’activation vaut {{ $activationTtl }} et ne sert qu’une fois.</p>
            @endif
        </x-admin.panel>

        <x-admin.panel title="Rôles">
            @if ($agent->staffRoles->isEmpty())
                <p class="text-base-content/70">Aucun rôle : cet agent n’accède à aucun module.</p>
            @else
                <ul class="flex flex-col gap-2">
                    @foreach ($agent->staffRoles as $assigned)
                        <li><strong class="font-medium">{{ $assigned->role->label() }}</strong> <span class="block text-sm text-base-content/70">{{ \App\Support\Admin\AdminModule::summaryFor($assigned->role) }}</span></li>
                    @endforeach
                </ul>
            @endif
        </x-admin.panel>

        <x-admin.panel title="Dossiers ouverts confiés">
            <dl class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                @foreach (['bsc' => 'BSC', 'field' => 'Demandes de terrain', 'tickets' => 'Tickets d’assistance'] as $key => $label)
                    <div><dt class="text-sm text-base-content/70">{{ $label }}</dt><dd class="text-2xl font-semibold tabular-nums">{{ $files[$key] }}</dd></div>
                @endforeach
            </dl>
        </x-admin.panel>

        <x-admin.panel title="Historique">
            @if ($events->isEmpty())
                <p class="text-base-content/70">Aucun événement enregistré.</p>
            @else
                <ol class="divide-y divide-base-300">
                    @foreach ($events as $event)
                        @php($type = \App\Support\Admin\StaffAccessEvent::from($event->action))
                        <li class="py-3 first:pt-0 last:pb-0">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                                <strong>{{ $type->label() }}</strong>
                                <time class="text-sm text-base-content/70 tabular-nums" datetime="{{ $event->created_at->toIso8601String() }}">{{ \App\Support\DisplayDate::format($event->created_at, 'DD/MM/YYYY HH:mm') }}</time>
                            </div>
                            <p class="text-sm text-base-content/70">Par {{ $event->user?->name ?? ($event->channel === \App\Enums\ActivityChannel::System ? 'une commande sur le serveur' : 'un compte supprimé') }}</p>
                            @foreach ($type->details($event->changes) as $detail)
                                <p class="mt-1 break-words whitespace-pre-line">{{ $detail }}</p>
                            @endforeach
                        </li>
                    @endforeach
                </ol>
            @endif
            @if ($events->hasPages())
                <x-admin.pagination :paginator="$events" />
            @endif
        </x-admin.panel>

        <x-slot:aside>
            @foreach (['Compte' => $account, 'Accès' => $access] as $title => $panel)
                <x-admin.action-panel :title="$title" :actions="$panel['actions']" :empty="$panel['refusals']->first()">
                    @if (collect($panel['actions'])->contains->available)
                        @foreach ($panel['refusals'] as $refusal)
                            <p class="text-sm text-base-content/70">{{ $refusal }}</p>
                        @endforeach
                    @endif
                    @if ($loop->first)
                        @can('updateStaff', $agent)
                            <a class="btn btn-outline btn-primary" href="{{ route('admin.staff.edit', $agent) }}">Modifier</a>
                        @endcan
                    @endif
                </x-admin.action-panel>
            @endforeach
            <p class="text-sm text-base-content/70">Votre mot de passe peut vous être demandé ; l’action est alors à recommencer.</p>
        </x-slot:aside>
    </x-admin.record-layout>
@endsection
