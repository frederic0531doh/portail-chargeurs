@extends('layouts.admin', ['title' => $notice->title_fr, 'breadcrumbs' => [['label' => 'Avis et informations', 'url' => route('admin.notices.index')], ['label' => $notice->title_fr]]])

@php
    use App\Enums\NoticePushTarget;
    use App\Support\Admin\NoticeEvent;
    use App\Support\DisplayDate;

    $date = fn ($value) => DisplayDate::format($value, 'DD/MM/YYYY HH:mm');
    $number = fn (int $value) => number_format($value, 0, ',', "\u{202F}");
    $recipientsLabel = fn (int $value) => $number($value).' '.($value > 1 ? 'chargeurs' : 'chargeur');
    $canUpdate = auth()->user()->can('update', $notice);
    $canPublish = auth()->user()->can('publish', $notice);
    $canDelete = auth()->user()->can('delete', $notice);
    $canPush = auth()->user()->can('sendPush', $notice);
    $pushFailed = old('_action') === 'envoi-push' && $errors->any();
    $target = $pushFailed ? old('target', 'all') : 'all';
    $pushBlocked = match (true) {
        $notice->push_sent_at !== null => null,
        ! $notice->is_published => __('domain.notice_push_unpublished'),
        $notice->isExpired() => __('domain.notice_push_expired'),
        default => null,
    };
@endphp

@section('content')
    <x-admin.record-layout eyebrow="Avis et informations · {{ $notice->kind->label() }}" :title="$notice->title_fr" :status="$state"
        :back="route('admin.notices.index')" back-label="Retour aux avis" aside-label="Publication de l’avis">

        <x-admin.panel>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-xl font-semibold">Contenu</h2>
                @if ($canUpdate)
                    <a class="btn btn-sm btn-outline btn-primary" href="{{ route('admin.notices.edit', $notice) }}"><x-admin.icon name="pencil" class="size-4" />Modifier l’avis</a>
                @endif
            </div>
            <div class="grid gap-6 md:grid-cols-2">
                @foreach (['fr' => 'Français', 'en' => 'Anglais'] as $locale => $language)
                    <div class="flex min-w-0 flex-col gap-2" lang="{{ $locale }}">
                        <p class="text-sm text-base-content/70">{{ $language }}</p>
                        <p class="text-lg font-semibold">@include('admin.notices.partials.text', ['text' => $notice->getAttribute('title_'.$locale)])</p>
                        <div>@include('admin.notices.partials.text', ['text' => $notice->getAttribute('body_'.$locale)])</div>
                    </div>
                @endforeach
            </div>
        </x-admin.panel>

        <x-admin.panel title="Historique">
            @if ($events->isEmpty())
                <p class="text-base-content/70">Aucun événement enregistré.</p>
            @else
                <ol class="divide-y divide-base-300">
                    @foreach ($events as $event)
                        <li class="py-3 first:pt-0 last:pb-0">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                                <strong>{{ NoticeEvent::from($event->action)->label() }}</strong>
                                <time class="text-sm text-base-content/70 tabular-nums" datetime="{{ $event->created_at->toIso8601String() }}">{{ $date($event->created_at) }}</time>
                            </div>
                            <p class="text-sm text-base-content/70">Par {{ $event->user?->name ?? 'un compte supprimé' }}</p>
                            @if ($event->action === NoticeEvent::PushSent->value && isset($event->changes['recipients']))
                                <p class="mt-1">{{ $recipientsLabel((int) $event->changes['recipients']) }}</p>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-admin.panel>

        <x-slot:aside>
            <x-admin.panel title="Publication">
                <dl class="grid gap-3">
                    <div><dt class="text-sm text-base-content/70">Statut</dt><dd><x-admin.status-badge :status="$state" /></dd></div>
                    <div><dt class="text-sm text-base-content/70">Date affichée</dt><dd class="tabular-nums">{{ $date($notice->displayedAt()) ?? '—' }}</dd></div>
                    <div><dt class="text-sm text-base-content/70">Début de validité</dt><dd class="tabular-nums">{{ $date($notice->starts_at) ?? 'Dès la publication' }}</dd></div>
                    <div><dt class="text-sm text-base-content/70">Fin de validité</dt><dd class="tabular-nums">{{ $date($notice->ends_at) ?? 'Sans fin' }}</dd></div>
                    <div><dt class="text-sm text-base-content/70">Première publication</dt><dd class="tabular-nums">{{ $date($notice->published_at) ?? 'Jamais publié' }}</dd></div>
                </dl>

                @if ($canPublish)
                    @if ($notice->is_published)
                        <button type="button" class="btn btn-outline" data-dialog-open="depublier-avis">Retirer de la publication</button>
                        <x-admin.confirm-modal id="depublier-avis" title="Retirer « {{ $notice->title_fr }} » de la publication ?" :action="route('admin.notices.unpublish', $notice)"
                            submit="Retirer de la publication" style="neutral"
                            warning="L’avis disparaît du portail et de l’application. Les notifications déjà reçues restent." />
                    @elseif ($notice->isExpired())
                        <p class="text-sm">{{ __('domain.notice_expired') }}</p>
                    @else
                        <button type="button" class="btn btn-accent font-bold" data-dialog-open="publier-avis">Publier l’avis</button>
                        <x-admin.confirm-modal id="publier-avis" title="Publier « {{ $notice->title_fr }} » ?" :action="route('admin.notices.publish', $notice)"
                            submit="Publier l’avis" style="success"
                            :warning="blank($notice->title_en) || blank($notice->body_en) ? 'Le texte anglais est encore à fournir : les visiteurs anglophones verront le texte français.' : null">
                            <p>
                                L’avis paraîtra sur l’accueil du portail et dans l’application
                                @if ($notice->starts_at?->isFuture()) à partir du {{ $date($notice->starts_at) }}@endif.
                                Aucune notification push n’est envoyée à la publication.
                            </p>
                        </x-admin.confirm-modal>
                    @endif
                @endif

                @if ($canDelete)
                    <button type="button" class="btn btn-ghost text-error self-start" data-dialog-open="supprimer-avis"><x-admin.icon name="trash" class="size-4" />Supprimer l’avis</button>
                    <x-admin.confirm-modal id="supprimer-avis" title="Supprimer « {{ $notice->title_fr }} » ?" :action="route('admin.notices.destroy', $notice)" method="delete"
                        submit="Supprimer l’avis" style="error"
                        warning="L’avis n’est plus lisible, ni sur le portail ni dans l’application, et disparaît de cette liste. Les notifications déjà reçues restent." />
                @endif
            </x-admin.panel>

            <x-admin.panel title="Notification push" id="push">
                @if ($notice->push_sent_at)
                    <dl class="grid gap-3">
                        <div><dt class="text-sm text-base-content/70">Envoyé le</dt><dd class="tabular-nums">{{ $date($notice->push_sent_at) }}</dd></div>
                        <div class="min-w-0 break-words"><dt class="text-sm text-base-content/70">Destinataires</dt><dd>@include('admin.notices.partials.push-target')</dd></div>
                        <div><dt class="text-sm text-base-content/70">Nombre de destinataires</dt><dd class="tabular-nums">{{ $recipientsLabel((int) $notice->push_recipients) }}</dd></div>
                    </dl>
                    <p class="text-sm text-base-content/70">Un avis ne s’envoie qu’une fois. Pour une nouvelle annonce, créez un nouvel avis.</p>
                @elseif ($pushBlocked)
                    <p class="text-sm text-base-content/70">Non envoyé.</p>
                    @if ($canPush)
                        <button type="button" class="btn btn-disabled self-start" disabled aria-describedby="push-indisponible">Envoyer en notification push</button>
                        <p id="push-indisponible" class="text-sm">{{ $pushBlocked }}</p>
                    @endif
                @else
                    <p class="text-sm text-base-content/70">Non envoyé. L’envoi notifie les chargeurs choisis, sur le portail et sur leur téléphone. Il est unique.</p>
                    @if ($canPush)
                        <button type="button" class="btn btn-primary self-start" data-dialog-open="envoi-push"><x-admin.icon name="megaphone" class="size-4" />Envoyer en notification push</button>
                        <x-admin.confirm-modal id="envoi-push" title="Envoyer « {{ $notice->title_fr }} » en notification push ?" :action="route('admin.notices.push', $notice)"
                            submit="Envoyer définitivement" style="primary"
                            warning="Envoi unique et définitif : il ne pourra être ni annulé ni renouvelé. Pour une nouvelle annonce, il faudra créer un nouvel avis.">
                            <fieldset class="flex flex-col gap-2" x-data="{ target: @js($target) }">
                                <legend class="mb-1 font-medium">Destinataires</legend>
                                @foreach ($targets as $value => $label)
                                    <label class="flex items-center gap-3">
                                        <input type="radio" name="target" value="{{ $value }}" class="radio radio-primary" x-model="target" @checked($target === $value)>
                                        <span>{{ $label }}@if ($value === NoticePushTarget::All->value) <span class="text-sm text-base-content/70">({{ $recipientsLabel($recipients['all'] ?? 0) }})</span>@endif</span>
                                    </label>
                                @endforeach
                                @error('target')<p class="text-sm text-error">{{ $message }}</p>@enderror

                                <div x-show="target === 'profile'" @if ($target !== 'profile') x-cloak @endif class="mt-2">
                                    <x-admin.form-field name="profile" type="select" label="Profil" :value="$pushFailed ? old('profile') : null" placeholder="Choisir un profil"
                                        :options="collect($profiles)->map(fn ($label, $value) => $label.' ('.$recipientsLabel($recipients[$value] ?? 0).')')->all()" />
                                </div>
                                <div x-show="target === 'organization'" @if ($target !== 'organization') x-cloak @endif class="mt-2">
                                    <x-admin.form-field name="organization" type="select" label="Structure" :value="$pushFailed ? old('organization') : null" placeholder="Choisir une structure"
                                        :options="$organizations->mapWithKeys(fn ($organization) => [$organization->uuid => $organization->legal_name.($organization->profile ? ' · '.$organization->profile->label() : '')])->all()"
                                        hint="Membres de la structure ayant accepté leur invitation, compte actif et adresse vérifiée." />
                                </div>
                            </fieldset>
                            <p class="text-sm text-base-content/70">Destinataires : chargeurs actifs à l’adresse vérifiée, membres d’une structure ciblée. Le nombre exact est donné après l’envoi.</p>
                        </x-admin.confirm-modal>
                    @endif
                @endif
            </x-admin.panel>
        </x-slot:aside>
    </x-admin.record-layout>
@endsection
