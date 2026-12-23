@php
    use App\Support\Admin\ServiceSheet;
    use App\Support\Admin\TicketEvent;
    use App\Support\DisplayDate;

    $date = fn ($value) => DisplayDate::format($value, 'DD/MM/YYYY HH:mm');
    $organization = $ticket->organization;
    $answerFailed = old('_action') === 'reponse' && $errors->any();
    $noteFailed = old('_action') === 'note' && $errors->any();
@endphp

@extends('layouts.admin', ['title' => $ticket->reference, 'breadcrumbs' => [['label' => 'Assistance', 'url' => route('admin.tickets.index')], ['label' => $ticket->reference]]])

@section('content')
    <x-admin.record-layout eyebrow="Assistance" :title="$ticket->reference.' — '.$ticket->subject" :status="$ticket->status"
        :since="$ticket->status->isOpen() && $ticket->status !== \App\Enums\TicketStatus::Resolved ? $ticket->created_at : null" :target="$target"
        :back="route('admin.tickets.index')" back-label="Retour aux tickets" aside-label="Traitement du ticket" :next="$next">

        <x-admin.panel title="Demandeur">
            <dl class="grid gap-3 sm:grid-cols-2">
                <div class="min-w-0 break-words"><dt class="text-sm text-base-content/70">Nom</dt><dd class="font-medium">{{ $ticket->name }}</dd></div>
                <div class="min-w-0 break-all"><dt class="text-sm text-base-content/70">E-mail</dt><dd><a class="link" href="mailto:{{ $ticket->email }}">{{ $ticket->email }}</a></dd></div>
                <div><dt class="text-sm text-base-content/70">Téléphone</dt><dd class="tabular-nums">{{ $ticket->phone ?: '—' }}</dd></div>
                <div class="min-w-0 break-words">
                    <dt class="text-sm text-base-content/70">{{ $ticket->isGuest() ? 'Compte' : 'Structure' }}</dt>
                    <dd>
                        @if ($ticket->isGuest())
                            Invité, sans compte <span class="block text-sm text-base-content/70">Il suit le ticket par le lien reçu par e-mail.</span>
                        @elseif ($organization && auth()->user()->can('admin.organizations'))
                            <a class="link link-primary font-medium" href="{{ route('admin.organizations.show', $organization) }}">{{ $organization->legal_name }}</a>
                        @else
                            {{ $organization?->legal_name ?? 'Structure supprimée' }}
                        @endif
                        @if ($organization?->ncc)<span class="block text-sm text-base-content/70">NCC {{ $organization->ncc }}</span>@endif
                    </dd>
                </div>
                <div><dt class="text-sm text-base-content/70">Service</dt><dd>{{ $ticket->service?->title_fr ?? 'Aucun service précisé' }}</dd></div>
                <div><dt class="text-sm text-base-content/70">Langue des e-mails</dt><dd>{{ $ticket->locale === 'en' ? 'Anglais' : 'Français' }}</dd></div>
                <div><dt class="text-sm text-base-content/70">Ouvert le</dt><dd class="tabular-nums">{{ $date($ticket->created_at) }}</dd></div>
                <div><dt class="text-sm text-base-content/70">Agent</dt><dd>{{ $ticket->assignee?->name ?? 'Sans agent' }}{{ $ticket->assignee && ! $ticket->assignee->is_active ? ' (compte désactivé)' : '' }}</dd></div>
            </dl>
        </x-admin.panel>

        <x-admin.panel title="Fil des messages">
            <ol class="flex flex-col gap-4" aria-label="Messages du ticket, du plus ancien au plus récent">
                <li class="rounded-box border border-base-300 p-4">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                        <strong>{{ $ticket->name }} <span class="font-normal text-base-content/70">— demandeur, ouverture</span></strong>
                        <time class="text-sm text-base-content/70 tabular-nums" datetime="{{ $ticket->created_at->toIso8601String() }}">{{ $date($ticket->created_at) }}</time>
                    </div>
                    <p class="mt-2 break-words whitespace-pre-line">{{ $ticket->body }}</p>
                    @if ($ticket->hasAttachment())
                        <a class="link link-primary mt-2 inline-flex items-center gap-1 break-all" href="{{ route('admin.tickets.attachment', $ticket) }}">
                            <x-admin.icon name="download" class="size-4" />{{ $ticket->attachment_name }} ({{ ServiceSheet::size($ticket->attachment_size) ?? '—' }})
                        </a>
                    @endif
                </li>
                @foreach ($ticket->messages as $message)
                    <li @class([
                        'rounded-box border p-4',
                        'border-warning bg-warning/10' => $message->is_internal,
                        'border-primary/30 bg-primary/5' => ! $message->is_internal && ! $message->from_requester,
                        'border-base-300' => ! $message->is_internal && $message->from_requester,
                    ])>
                        <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                            <strong>
                                @if ($message->from_requester)
                                    {{ $ticket->name }} <span class="font-normal text-base-content/70">— demandeur</span>
                                @else
                                    {{ $message->user?->name ?? 'Agent supprimé' }} <span class="font-normal text-base-content/70">— {{ $message->is_internal ? 'agent' : 'Assistance OIC' }}</span>
                                @endif
                            </strong>
                            <time class="text-sm text-base-content/70 tabular-nums" datetime="{{ $message->created_at->toIso8601String() }}">{{ $date($message->created_at) }}</time>
                        </div>
                        @if ($message->is_internal)
                            <p class="mt-1 inline-flex items-center gap-1 text-sm font-semibold"><x-admin.icon name="lock" class="size-4" />Note interne, non visible du demandeur</p>
                        @endif
                        <p class="mt-2 break-words whitespace-pre-line">{{ $message->body }}</p>
                        @if ($message->hasAttachment())
                            <a class="link link-primary mt-2 inline-flex items-center gap-1 break-all" href="{{ route('admin.tickets.messages.attachment', [$ticket, $message->uuid]) }}">
                                <x-admin.icon name="download" class="size-4" />{{ $message->attachment_name }} ({{ ServiceSheet::size($message->attachment_size) ?? '—' }})
                            </a>
                        @endif
                    </li>
                @endforeach
            </ol>
        </x-admin.panel>

        <x-admin.status-timeline :record="$ticket" title="Historique des statuts" />

        <x-admin.panel title="Journal">
            @if ($events->isEmpty())
                <p class="text-base-content/70">Aucun événement enregistré.</p>
            @else
                <ol class="divide-y divide-base-300">
                    @foreach ($events as $event)
                        @php($type = TicketEvent::from($event->action))
                        <li class="py-3 first:pt-0 last:pb-0">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                                <strong>{{ $type->label() }}</strong>
                                <time class="text-sm text-base-content/70 tabular-nums" datetime="{{ $event->created_at->toIso8601String() }}">{{ $date($event->created_at) }}</time>
                            </div>
                            @foreach ($type->details($event->changes, $agentNames) as $detail)
                                <p class="break-words">{{ $detail }}</p>
                            @endforeach
                            <p class="text-sm text-base-content/70">Par {{ $event->user?->name ?? ($event->channel === \App\Enums\ActivityChannel::System ? 'le système' : 'le demandeur') }} — {{ $event->channel->label() }}</p>
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-admin.panel>

        <x-slot:aside>
            <x-admin.action-panel :actions="$actions" title="Traitement"
                :empty="$ticket->status->isOpen() ? 'Aucune action possible pour ce ticket avec vos droits.' : 'Ticket clôturé : le demandeur doit ouvrir un nouveau ticket. La note interne reste possible.'" />

            @if ($canAnswer)
                <x-admin.panel title="Répondre au demandeur" id="reponse">
                    <form method="post" action="{{ route('admin.tickets.answer', $ticket) }}" enctype="multipart/form-data" class="flex flex-col gap-3" data-once>
                        @csrf
                        <input type="hidden" name="_action" value="reponse">
                        <div class="flex flex-col gap-1">
                            <label for="reponse-texte" class="font-medium">Réponse <span class="text-sm font-normal">(obligatoire, lue par le demandeur)</span></label>
                            <textarea id="reponse-texte" name="body" rows="6" maxlength="{{ $bodyMax }}" required
                                @class(['textarea w-full', 'textarea-error' => $answerFailed && $errors->has('body')])
                                @if ($answerFailed && $errors->has('body')) aria-invalid="true" aria-describedby="reponse-texte-erreur" @endif>{{ $answerFailed ? old('body') : '' }}</textarea>
                            @if ($answerFailed && $errors->has('body'))<p id="reponse-texte-erreur" class="text-sm text-error">{{ $errors->first('body') }}</p>@endif
                        </div>
                        <x-admin.file-upload name="attachment" label="Pièce jointe (facultative)" :max-bytes="$attachmentMaxKb * 1024"
                            :error="$answerFailed ? $errors->first('attachment') : ''" hint="PDF, JPEG ou PNG, {{ intdiv($attachmentMaxKb, 1024) }} Mo au plus." />
                        <p class="text-sm text-base-content/70">{{ $ticket->isGuest() ? 'Envoyée par e-mail, avec le lien de suivi.' : 'Affichée dans l’espace du chargeur, avec une notification et un e-mail.' }}</p>
                        <button class="btn btn-accent font-bold">Envoyer la réponse</button>
                    </form>
                </x-admin.panel>
            @endif

            @if ($canNote)
                <x-admin.panel title="Note interne" id="note">
                    <form method="post" action="{{ route('admin.tickets.note', $ticket) }}" class="flex flex-col gap-3" data-once>
                        @csrf
                        <input type="hidden" name="_action" value="note">
                        <div class="flex flex-col gap-1">
                            <label for="note-texte" class="font-medium">Note <span class="text-sm font-normal">(obligatoire, agents seulement)</span></label>
                            <textarea id="note-texte" name="body" rows="4" maxlength="{{ $bodyMax }}" required
                                @class(['textarea w-full', 'textarea-error' => $noteFailed && $errors->has('body')])
                                @if ($noteFailed && $errors->has('body')) aria-invalid="true" aria-describedby="note-texte-erreur" @endif>{{ $noteFailed ? old('body') : '' }}</textarea>
                            @if ($noteFailed && $errors->has('body'))<p id="note-texte-erreur" class="text-sm text-error">{{ $errors->first('body') }}</p>@endif
                        </div>
                        <p class="text-sm text-base-content/70">Jamais montrée au demandeur, ni envoyée par e-mail. Aucune notification.</p>
                        <button class="btn btn-neutral btn-outline">Ajouter la note</button>
                    </form>
                </x-admin.panel>
            @endif
        </x-slot:aside>
    </x-admin.record-layout>
@endsection
