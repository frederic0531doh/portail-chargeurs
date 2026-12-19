@extends('layouts.admin', ['title' => $agent->name, 'breadcrumbs' => [['label' => 'Agents OIC', 'url' => route('admin.staff.index')], ['label' => $agent->name]]])

@section('content')
    @if (request()->boolean('interrompu'))
        <div class="alert alert-warning" role="status">
            <span class="font-medium">La demande précédente n’a pas été envoyée : votre mot de passe devait d’abord être confirmé. Vous pouvez la recommencer.</span>
        </div>
    @endif

    <x-admin.record-layout eyebrow="Agent OIC" :title="$agent->name" :back="route('admin.staff.index')" back-label="Retour aux agents" aside-label="Accès de l’agent">
        <x-admin.panel title="Compte">
            <dl class="grid gap-3 sm:grid-cols-2">
                <div class="min-w-0"><dt class="text-sm text-base-content/70">E-mail</dt><dd class="break-words">{{ $agent->email }}</dd></div>
                <div><dt class="text-sm text-base-content/70">Rôles</dt><dd>{{ $agent->staffRoles->map(fn ($assigned) => $assigned->role->label())->join(', ') ?: 'Aucun rôle' }}</dd></div>
                <div><dt class="text-sm text-base-content/70">Compte</dt><dd>@include('admin.staff.account-badge')</dd></div>
                <div><dt class="text-sm text-base-content/70">Double authentification</dt><dd><x-admin.status-badge :status="\App\Support\Admin\TwoFactorState::of($agent)" /></dd></div>
                <div><dt class="text-sm text-base-content/70">Dernière connexion</dt><dd>{{ \App\Support\DisplayDate::format($agent->last_login_at, 'DD/MM/YYYY HH:mm') ?? 'Jamais' }}</dd></div>
            </dl>
        </x-admin.panel>

        <x-admin.panel title="Journal des accès">
            @if ($events->isEmpty())
                <p class="text-base-content/70">Aucun événement enregistré.</p>
            @else
                <ol class="divide-y divide-base-300">
                    @foreach ($events as $event)
                        <li class="py-3 first:pt-0 last:pb-0">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                                <strong>{{ \App\Support\Admin\StaffAccessEvent::from($event->action)->label() }}</strong>
                                <time class="text-sm text-base-content/70 tabular-nums" datetime="{{ $event->created_at->toIso8601String() }}">{{ \App\Support\DisplayDate::format($event->created_at, 'DD/MM/YYYY HH:mm') }}</time>
                            </div>
                            <p class="text-sm text-base-content/70">Par {{ $event->user?->name ?? ($event->channel === \App\Enums\ActivityChannel::System ? 'une commande sur le serveur' : 'un compte supprimé') }}</p>
                            {{-- Seul le motif est affiché, jamais le reste de `changes`. --}}
                            @if (is_string($event->changes['reason'] ?? null))
                                <p class="mt-1 break-words whitespace-pre-line">Motif : {{ $event->changes['reason'] }}</p>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @endif
            @if ($events->hasPages())
                <x-admin.pagination :paginator="$events" />
            @endif
        </x-admin.panel>

        <x-slot:aside>
            <x-admin.action-panel title="Réinitialiser les accès" :actions="$actions" :empty="$refusals->first()">
                @if (collect($actions)->contains->available)
                    @foreach ($refusals as $refusal)
                        <p class="text-sm text-base-content/70">{{ $refusal }}</p>
                    @endforeach
                    <p class="text-sm text-base-content/70">Chaque action ferme les sessions de l’agent. Votre mot de passe peut vous être demandé ; l’action est alors à recommencer.</p>
                @endif
            </x-admin.action-panel>
        </x-slot:aside>
    </x-admin.record-layout>
@endsection
