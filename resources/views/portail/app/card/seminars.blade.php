{{--
    Séminaires de formation (App-CarteChargeur.dc.html, #seminaires ; ancre des e-mails de notification). Deux onglets
    en puces : « À venir » (calendrier, formulaire d'inscription) et « Mes inscriptions » (structure active).
    Inscription : RegistrationAbilities::canRegister() ; boutons d'une inscription : RegistrationAbilities::for().
--}}
@php
    use App\Enums\PaymentStatus;
    use App\Enums\SeminarRegistrationStatus;
    use App\Support\Money;

    $mine = $registrations->count();
    $registerUrls = $registrable->map(fn ($session) => route('app.seminars.register', $session))->all();
    $registerTitles = $registrable->map(fn ($session) => $session->t('title'))->all();
    $formOpen = $openedSession !== null;
@endphp
<section id="seminaires" class="ep-card cc-seminars" aria-labelledby="cc-seminars" x-data="portailTabs(@js($seminarTab))">
    <div class="cc-seminars-head">
        <h2 class="ep-h3" id="cc-seminars">{{ __('portail.services.form_long') }}</h2>
        <span class="ep-chips" role="tablist" aria-label="{{ __('portail.services.form_long') }}" @keydown="move($event)">
            @foreach (['calendar' => __('portail.seminars.upcoming'), 'mine' => __('portail.seminars.mine', ['count' => $mine])] as $key => $text)
                <button type="button" role="tab" id="seminaires-{{ $key }}" data-tab="{{ $key }}" aria-controls="seminaires-{{ $key }}-panneau"
                    @class(['ep-chip', 'cc-chip', 'ep-chip--dark' => $key === $seminarTab, 'ep-chip--tint' => $key !== $seminarTab])
                    aria-selected="{{ $key === $seminarTab ? 'true' : 'false' }}" tabindex="{{ $key === $seminarTab ? 0 : -1 }}"
                    @click="tab = $el.dataset.tab" :class="tab === $el.dataset.tab ? 'ep-chip--dark' : 'ep-chip--tint'"
                    :aria-selected="tab === $el.dataset.tab ? 'true' : 'false'" :tabindex="tab === $el.dataset.tab ? 0 : -1">{{ $text }}</button>
            @endforeach
        </span>
    </div>

    {{-- Calendrier --}}
    <div role="tabpanel" id="seminaires-calendar-panneau" aria-labelledby="seminaires-calendar" tabindex="0" class="cc-panel" x-show="tab === 'calendar'" @if ($seminarTab !== 'calendar') x-cloak @endif
        x-data="{ register: @js($openedSession ?? ''), urls: @js((object) $registerUrls), titles: @js((object) $registerTitles) }">
        @error('inscription')<p class="dc-refusal" role="alert">{{ $message }}</p>@enderror

        @if ($sessions->isEmpty())
            <x-portail.empty-state icon="form" :title="__('portail.seminars.empty')" :text="__('portail.seminars.empty_text')" />
        @else
            <x-portail.data-table min-width="680px" :caption="__('portail.seminars.calendar_caption')" :columns="[__('portail.table.session') => '42%', __('portail.table.date') => '18%', __('portail.table.place') => '18%', __('portail.table.action') => '22%']">
                @foreach ($sessions as $session)
                    @php
                        $registered = $registeredBySession[$session->id] ?? 0;
                        $fee = $seminars->fee($session);
                        $dates = $seminars->dates($session);
                    @endphp
                    <tr @class(['cc-cancelled' => $session->isCancelled()])>
                        <td>
                            <span class="cc-session">
                                <span class="ep-xs">{{ $session->kind->label() }}</span>
                                <x-portail.translated :model="$session" field="title" class="ep-label" />
                                @if ($session->isCancelled())
                                    <span class="cc-session-tags"><x-portail.status-badge color="draft" :label="__('portail.seminars.cancelled')" /></span>
                                    <span class="ep-xs">{{ filled($session->cancellation_reason) ? __('portail.card.reason', ['reason' => $session->cancellation_reason]) : __('portail.card.reason_missing') }}</span>
                                @else
                                    <span class="ep-xs">{{ $fee ? __('portail.seminars.fee', ['amount' => $fee]) : __('portail.seminars.fee_missing') }} · {{ $seminars->seats($session) }}</span>
                                @endif
                            </span>
                        </td>
                        <td>{!! $dates ? e($dates) : '<span lang="fr">[à fournir]</span>' !!}</td>
                        <td><span class="cc-session"><span>{{ $session->city }}</span>@if (filled($session->venue))<span class="ep-xs">{{ $session->venue }}</span>@endif</span></td>
                        <td>
                            <span class="cc-cell-actions">
                                @if ($registered)
                                    <x-portail.status-badge color="ok" :label="trans_choice('portail.seminars.registered', $registered)" />
                                @endif
                                @if ($registrable->has($session->uuid))
                                    <a href="{{ route('app.card', ['inscription' => $session->uuid]) }}#inscription" aria-controls="inscription"
                                        @click.prevent="register = @js($session->uuid); $nextTick(() => $refs.participant.focus())">{{ __('portail.seminars.register') }}<span class="sr-only"> · <x-portail.translated :model="$session" field="title" /></span></a>
                                @elseif (! $session->isCancelled() && ! $registered)
                                    <span class="ep-xs">{{ $session->acceptsRegistrations() && $session->seatsLeft() === 0 ? __('portail.seminars.full') : ($session->acceptsRegistrations() ? '—' : __('portail.seminars.closed')) }}</span>
                                @endif
                            </span>
                        </td>
                    </tr>
                @endforeach
            </x-portail.data-table>

            @foreach ($seminarBlockers as $text)<p class="dc-blocked">{{ $text }}</p>@endforeach
        @endif

        @if ($registrable->isNotEmpty())
            {{-- Formulaire d'inscription, rouvert sur la même session après une erreur (?inscription=). --}}
            <form method="post" id="inscription" class="cc-register" :action="urls[register]" @if ($formOpen) action="{{ $registerUrls[$openedSession] }}" @endif
                x-show="register !== ''" @unless ($formOpen) x-cloak @endunless data-once aria-labelledby="cc-register">
                @csrf
                <x-portail.creation-fields />
                <div class="cc-register-head">
                    <h3 class="ep-h4" id="cc-register">{{ __('portail.seminars.form.title') }}</h3>
                    <p class="ep-sm">{{ __('portail.seminars.form.session') }} <b x-text="titles[register]">{{ $formOpen ? $registerTitles[$openedSession] : '' }}</b></p>
                </div>
                <div class="ep-form">
                    <x-portail.field name="participant_name" :label="__('portail.seminars.form.participant_name')" required autocomplete="name" maxlength="255" x-ref="participant" />
                    <x-portail.field name="participant_email" type="email" :label="__('portail.seminars.form.participant_email')" :help="__('portail.seminars.form.email_help')" required autocomplete="email" maxlength="255" />
                    <x-portail.field name="participant_phone" type="tel" :label="__('portail.seminars.form.participant_phone')" :help="__('portail.seminars.form.phone_help')" autocomplete="tel" maxlength="30" />
                </div>
                <div class="dc-actions">
                    <x-portail.pill type="submit" icon="arrow">{{ __('portail.seminars.form.submit') }}</x-portail.pill>
                    <x-portail.pill variant="line" @click="register = ''">{{ __('portail.seminars.form.close') }}</x-portail.pill>
                </div>
            </form>
        @endif
    </div>

    {{-- Inscriptions de la structure --}}
    <div role="tabpanel" id="seminaires-mine-panneau" aria-labelledby="seminaires-mine" tabindex="0" class="cc-panel" x-show="tab === 'mine'" @if ($seminarTab !== 'mine') x-cloak @endif>
        @if ($registrations->isEmpty())
            <x-portail.empty-state icon="form" :title="__('portail.seminars.mine_empty')" :text="__('portail.seminars.mine_empty_text')" />
        @else
            <x-portail.data-table min-width="860px" :caption="__('portail.seminars.mine_caption')" :columns="[__('portail.table.reference') => '16%', __('portail.seminars.participant') => '22%', __('portail.table.session') => '26%', __('portail.table.status') => '16%', __('portail.seminars.actions') => '20%']">
                @foreach ($registrations as $registration)
                    @php
                        $can = $seminars->abilities(auth()->user(), $registration);
                        $session = $registration->session;
                        $amount = $registration->amountDue();
                        $paid = $registration->hasConfirmedPayment();
                        $deadline = $seminars->deadline($registration);
                        $open = in_array($registration->status, [SeminarRegistrationStatus::Pending, SeminarRegistrationStatus::Confirmed], true);
                    @endphp
                    <tr>
                        <td class="ref">{{ $registration->reference }}</td>
                        <td><span class="cc-session"><span>{{ $registration->participant_name }}</span><span class="ep-xs cc-break">{{ $registration->participant_email }}</span>@if ($registration->participant_phone)<span class="ep-xs">{{ $registration->participant_phone }}</span>@endif</span></td>
                        <td>
                            <span class="cc-session">
                                <x-portail.translated :model="$session" field="title" />
                                <span class="ep-xs">{{ $seminars->dates($session) ?? '[à fournir]' }} · {{ $session->city }}</span>
                                @if ($session->isCancelled())<span class="ep-xs">{{ __('portail.seminars.cancelled') }}</span>@endif
                            </span>
                        </td>
                        <td>
                            <span class="cc-session">
                                <x-portail.status-badge :status="$registration->status" />
                                @if ($registration->status === SeminarRegistrationStatus::Cancelled && filled($registration->cancellation_reason))
                                    <span class="ep-xs">{{ __('portail.card.reason', ['reason' => $registration->cancellation_reason]) }}</span>
                                @elseif ($paid)
                                    <span class="ep-xs">{{ __('portail.seminars.paid') }}</span>
                                @elseif ($amount !== null)
                                    <span class="ep-xs">{{ __('portail.seminars.to_pay', ['amount' => Money::xof($amount)]) }}</span>
                                    @if ($registration->latestPayment?->status === PaymentStatus::Failed)<span class="ep-xs cc-alert">{{ __('portail.bsc.payment.failed') }}</span>@endif
                                @elseif ($registration->status === SeminarRegistrationStatus::Pending)
                                    <span class="ep-xs">{{ __('portail.seminars.awaiting_oic') }}</span>
                                @endif
                            </span>
                        </td>
                        <td>
                            <span class="cc-cell-actions">
                                @if ($can['can_pay'])
                                    <form method="post" action="{{ route('app.seminars.pay', $registration->uuid) }}" data-once>
                                        @csrf
                                        <x-portail.creation-fields />
                                        <x-portail.pill type="submit" small>{{ __('portail.seminars.'.($seminars->hasPendingPayment($registration) ? 'pay_again' : 'pay')) }}<span class="sr-only"> · {{ $registration->reference }}</span></x-portail.pill>
                                    </form>
                                @endif
                                @if ($can['can_download_certificate'])
                                    <a href="{{ $seminars->certificateUrl($registration) }}">{{ __('portail.seminars.certificate') }}<span class="sr-only"> · {{ $registration->reference }}</span></a>
                                @elseif ($registration->deservesCertificate())
                                    <span class="ep-xs">{{ __('portail.seminars.certificate_pending') }}</span>
                                @endif
                                @if ($can['can_cancel'])
                                    <x-portail.disclosure :label="__('portail.seminars.cancel')" :context="$registration->reference" danger>
                                        <p class="ep-xs">{{ __('portail.seminars.cancel_text', ['deadline' => $deadline]) }}</p>
                                        <form method="post" action="{{ route('app.seminars.cancel', $registration->uuid) }}" data-once>
                                            @csrf
                                            <x-portail.pill variant="line" type="submit" small>{{ __('portail.seminars.cancel_confirm') }}</x-portail.pill>
                                        </form>
                                    </x-portail.disclosure>
                                    <span class="ep-xs">{{ __('portail.seminars.cancel_until', ['deadline' => $deadline]) }}</span>
                                @elseif ($open && $paid)
                                    <span class="ep-xs">{{ __('portail.seminars.cancel_paid') }}</span>
                                @elseif ($open && $deadline && ! $session->isCancelled() && now()->gte($session->cancellationDeadline()))
                                    <span class="ep-xs">{{ __('portail.seminars.cancel_closed') }}</span>
                                @endif
                                @if ($seminars->simulated($registration))
                                    <span class="ep-xs">{{ __('portail.bsc.payment.simulated') }}</span>
                                    @if (app()->isLocal())<code tabindex="0">php artisan portail:simulate-payment {{ $registration->latestPayment->uuid }}</code>@endif
                                @endif
                            </span>
                        </td>
                    </tr>
                @endforeach
            </x-portail.data-table>
        @endif
    </div>
</section>
