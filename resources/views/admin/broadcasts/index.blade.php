@extends('layouts.admin', ['title' => 'Notifications', 'breadcrumbs' => [['label' => 'Notifications']]])

@php
    use App\Enums\NoticePushTarget;
    use App\Support\Admin\BroadcastState;
    use App\Support\DisplayDate;

    $number = fn (int $value) => number_format($value, 0, ',', "\u{202F}");
    $recipientsLabel = fn (int $value) => $number($value).' '.($value > 1 ? 'chargeurs' : 'chargeur');
    $target = old('target', NoticePushTarget::All->value);
    $canSend = auth()->user()->can('create', App\Models\NotificationBroadcast::class);
@endphp

@section('content')
    <x-admin.page-header eyebrow="Relation" title="Notifications"
        subtitle="Message de l’OIC envoyé aux chargeurs, en notification push et/ou par e-mail. Mêmes destinataires que les avis." />

    @if ($canSend)
        <x-admin.panel title="Nouvel envoi">
            <form method="post" action="{{ route('admin.notifications.store') }}" id="envoi-cible" class="flex flex-col gap-5" x-data="{ target: @js($target) }">
                @csrf
                <x-admin.translatable-field field="title" label="Titre" :required="true" maxlength="120" />
                <x-admin.translatable-field field="body" label="Texte" type="textarea" :required="true" maxlength="1000" rows="4" />
                <p class="-mt-3 text-sm text-base-content/70">L’anglais est facultatif : à défaut, les destinataires anglophones reçoivent le texte français.</p>

                <x-admin.checkbox-group name="channels" label="Canaux" :options="$channels" :values="[\App\Enums\BroadcastChannel::Push->value]" :required="true"
                    hint="Au moins un canal." />

                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-1 font-medium">Destinataires <span class="text-sm font-normal text-base-content/70">(obligatoire)</span></legend>
                    @foreach ($targets as $value => $label)
                        <label class="flex items-center gap-3">
                            <input type="radio" name="target" value="{{ $value }}" class="radio radio-primary" x-model="target" @checked($target === $value)>
                            <span>{{ $label }}@if ($value === NoticePushTarget::All->value) <span class="text-sm text-base-content/70">({{ $recipientsLabel($recipients['all'] ?? 0) }})</span>@endif</span>
                        </label>
                    @endforeach
                    @error('target')<p class="text-sm text-error">{{ $message }}</p>@enderror

                    <div x-show="target === 'profile'" @if ($target !== 'profile') x-cloak @endif class="mt-2 max-w-md">
                        <x-admin.form-field name="profile" type="select" label="Profil" placeholder="Choisir un profil"
                            :options="collect($profiles)->map(fn ($label, $value) => $label.' ('.$recipientsLabel($recipients[$value] ?? 0).')')->all()" />
                    </div>
                    <div x-show="target === 'organization'" @if ($target !== 'organization') x-cloak @endif class="mt-2 max-w-md">
                        <x-admin.form-field name="organization" type="select" label="Structure" placeholder="Choisir une structure"
                            :options="$organizations->mapWithKeys(fn ($organization) => [$organization->uuid => $organization->legal_name.($organization->profile ? ' · '.$organization->profile->label() : '')])->all()"
                            hint="Membres de la structure ayant accepté leur invitation, compte actif et adresse vérifiée." />
                    </div>
                </fieldset>
                <p class="text-sm text-base-content/70">Nombre indicatif : chargeurs actifs à l’adresse vérifiée, membres d’une structure ciblée. Le nombre exact, et celui des appareils, figurent dans l’historique.</p>

                <div>
                    <button type="button" class="btn btn-accent font-bold" data-dialog-open="confirmer-envoi" aria-haspopup="dialog"><x-admin.icon name="megaphone" class="size-4" />Envoyer…</button>
                </div>
            </form>

            <dialog id="confirmer-envoi" class="modal" aria-labelledby="confirmer-envoi-titre">
                <div class="modal-box text-left">
                    <h3 id="confirmer-envoi-titre" class="text-xl font-semibold">Envoyer ce message maintenant ?</h3>
                    <div class="alert alert-warning mt-4" role="note"><span class="font-medium">L’envoi est immédiat et définitif : il ne pourra être ni annulé ni modifié une fois parti.</span></div>
                    <div class="modal-action flex-wrap">
                        <button type="button" class="btn btn-ghost" data-dialog-close>Revenir au message</button>
                        <button type="submit" form="envoi-cible" class="btn btn-accent font-bold">Envoyer définitivement</button>
                    </div>
                </div>
                <form method="dialog" class="modal-backdrop"><button tabindex="-1">Fermer</button></form>
            </dialog>
        </x-admin.panel>
    @endif

    <x-admin.data-table id="envois" caption="Historique des envois" :rows="$broadcasts" empty="Aucun envoi pour l’instant."
        :columns="['title' => 'Message', 'sender' => 'Expéditeur', 'date' => 'Date', 'target' => 'Destinataires', 'channels' => 'Canaux', 'recipients' => ['label' => 'Chargeurs', 'class' => 'text-right'], 'devices' => ['label' => 'Appareils', 'class' => 'text-right'], 'state' => 'État']">
        @foreach ($broadcasts as $broadcast)
            <tr>
                <th scope="row" class="min-w-56 break-words"><a class="link link-primary" href="{{ route('admin.notifications.show', $broadcast) }}">{{ $broadcast->title_fr }}</a></th>
                <td class="whitespace-nowrap">{{ $broadcast->sender?->name ?? 'Compte supprimé' }}</td>
                <td class="whitespace-nowrap tabular-nums">{{ DisplayDate::format($broadcast->created_at, 'DD/MM/YYYY HH:mm') }}</td>
                <td class="min-w-40 break-words">{{ BroadcastState::target($broadcast) }}</td>
                <td class="whitespace-nowrap">{{ $broadcast->channels->map->label()->join(', ') }}</td>
                <td class="text-right tabular-nums">{{ $number((int) $broadcast->recipients) }}</td>
                <td class="text-right tabular-nums">{{ $broadcast->sendsPush() ? $number((int) $broadcast->devices) : '—' }}</td>
                <td><x-admin.status-badge :status="BroadcastState::of($broadcast)" /></td>
            </tr>
        @endforeach
    </x-admin.data-table>
@endsection
