{{--
    App-Documents.dc.html, onglet BSC : demande en 5 étapes. `bsc` n'existe pas encore en base sur /espace/bsc/nouveau.
    Tout se fait aussi sans JavaScript : chaque bouton enregistre, puis mène à l'étape suivante, à la précédente, ou reste.
--}}
@php
    use App\Enums\BscDocumentKind;
    use App\Enums\BscStatus;
    use App\Enums\Packaging;
    use App\Http\Controllers\Portail\Support\Figure;
    use App\Http\Controllers\Portail\Support\UploadLimit;

    $steps = __('portail.bsc_steps');
    $name = $steps[$step - 1];
    $isNew = ! $bsc->exists;
    $isComplement = $bsc->status === BscStatus::Incomplete;
    $heading = $isNew ? __('portail.bsc.new') : __($isComplement ? 'portail.bsc.to_complete' : 'portail.bsc.request', ['reference' => $bsc->reference]);
    $links = $isNew ? [] : collect(range(1, 5))->mapWithKeys(fn (int $number) => [$number => route('app.bsc.step', [$bsc, $number])])->all();
    $choose = ['' => __('portail.bsc.choose')];
@endphp
@extends('layouts.portail-app', ['active' => 'bsc', 'title' => ($isNew ? __('portail.bsc.new') : $bsc->reference).', '.__('portail.bsc.step_title', ['step' => $step, 'name' => $name])])

@section('content')
    <x-portail.page-title :eyebrow="__('portail.footer.online')" :title="__('portail.app.documents')">@include('portail.app.documents.tabs', ['doc' => 'bsc'])</x-portail.page-title>

    <x-portail.steps :steps="$steps" :current="$step" :done="$done" :links="$links" :label="__('portail.app.bsc_steps')" />

    @if ($isComplement && filled($bsc->complement_reason))
        <div class="db-notice">
            <p class="ep-h4">{{ __('portail.bsc.complement') }}</p>
            <p class="db-reason">{{ $bsc->complement_reason }}</p>
        </div>
    @endif

    <div class="dc-columns">
        <section class="ep-card dc-main" aria-labelledby="etape">
            <div class="dc-head">
                <h2 class="ep-h3" id="etape">{{ $heading }}<span class="sr-only">, {{ $name }}</span></h2>
                @if ($isNew)
                    <span class="st st--draft">{{ __('portail.bsc.not_saved') }}</span>
                @elseif ($isComplement)
                    <x-portail.status-badge :status="$bsc->status" />
                @else
                    <span class="st st--draft">{{ \App\Http\Controllers\Portail\Support\BscScreen::saved($bsc) }}</span>
                @endif
            </div>

            @if ($step <= 2)
                <form method="post" action="{{ $isNew ? route('app.bsc.store') : route('app.bsc.update', [$bsc, $step]) }}" class="dc-form" novalidate data-once>
                    @csrf
                    @if ($isNew)
                        {{-- Reconnaît un formulaire envoyé deux fois : un seul brouillon est créé. --}}
                        <input type="hidden" name="cle" value="{{ old('cle', (string) Str::uuid()) }}" autocomplete="off">
                    @else
                        @method('put')
                    @endif
                    {{-- Touche Entrée : « Continuer », et non le premier bouton visible. --}}
                    <button type="submit" name="suite" value="continuer" class="sr-only" tabindex="-1" aria-hidden="true">{{ __('portail.bsc.actions.continue') }}</button>

                    @if ($errors->any())
                        <p class="flash flash--error" role="alert">{{ __('portail.bsc.errors.summary') }}</p>
                    @endif
                    <p class="ep-xs">{{ __('portail.bsc.required_note') }}</p>

                    <div class="ep-form">
                        @if ($step === 1)
                            <x-portail.field name="vessel_name" :label="__('portail.bsc.fields.vessel_name')" :value="$bsc->vessel_name" required maxlength="255" />
                            <x-portail.field name="voyage_number" :label="__('portail.bsc.fields.voyage_number')" :value="$bsc->voyage_number" maxlength="50" />
                            <x-portail.field name="bill_of_lading" :label="__('portail.bsc.fields.bill_of_lading')" :value="$bsc->bill_of_lading" required maxlength="100" />
                            <x-portail.field name="eta" type="date" :label="__('portail.bsc.fields.eta')" :value="$bsc->eta?->format('Y-m-d')" required />
                            <x-portail.field name="port_of_loading" :label="__('portail.bsc.fields.port_of_loading')" :value="$bsc->port_of_loading" :help="__('portail.bsc.help.port')" required maxlength="5" list="ports" autocomplete="off" autocapitalize="characters" />
                            <x-portail.field name="port_of_discharge" :label="__('portail.bsc.fields.port_of_discharge')" :value="$bsc->port_of_discharge" :help="__('portail.bsc.help.port')" required maxlength="5" list="ports" autocomplete="off" autocapitalize="characters" />
                            <x-portail.field name="shipper_name" :label="__('portail.bsc.fields.shipper_name')" :value="$bsc->shipper_name" maxlength="255" />
                            <x-portail.field name="consignee_name" :label="__('portail.bsc.fields.consignee_name')" :value="$bsc->consignee_name" maxlength="255" />
                            <datalist id="ports">@foreach (__('portail.ports') as $code => $port)<option value="{{ $code }}">{{ $port }}</option>@endforeach</datalist>
                        @else
                            <x-portail.field name="goods_description" :label="__('portail.bsc.fields.goods_description')" :value="$bsc->goods_description" required full maxlength="2000" />
                            <x-portail.field name="hs_code" :label="__('portail.bsc.fields.hs_code')" :value="$bsc->hs_code" required inputmode="decimal" autocomplete="off" />
                            <x-portail.field name="packaging" type="select" :label="__('portail.bsc.fields.packaging')" :value="$bsc->packaging?->value" :options="$choose + Packaging::options()" required />
                            <x-portail.field name="containers_count" type="number" :label="__('portail.bsc.fields.containers_count')" :value="$bsc->containers_count" min="1" step="1" />
                            <x-portail.field name="gross_weight_kg" :label="__('portail.bsc.fields.gross_weight_kg')" :value="Figure::input($bsc->gross_weight_kg)" required inputmode="decimal" autocomplete="off" />
                            <x-portail.field name="fob_value" :label="__('portail.bsc.fields.fob_value')" :value="Figure::input($bsc->fob_value)" required inputmode="decimal" autocomplete="off" />
                            <x-portail.field name="currency" type="select" :label="__('portail.bsc.fields.currency')" :value="$bsc->currency" :options="$choose + array_combine(config('portail.bsc.currencies'), config('portail.bsc.currencies'))" required />
                            <x-portail.field name="container_numbers" type="textarea" :label="__('portail.bsc.fields.container_numbers')" :value="implode(PHP_EOL, $bsc->container_numbers ?? [])" :help="__('portail.bsc.help.containers')" full autocomplete="off" spellcheck="false" />
                        @endif
                    </div>

                    <div class="dc-nav">
                        @if ($step === 1)
                            <x-portail.pill variant="line" :href="route('app.bsc.index')">{{ __('portail.actions.back') }}</x-portail.pill>
                        @else
                            <x-portail.pill variant="line" type="submit" name="suite" value="precedente">{{ __('portail.actions.previous_step') }}</x-portail.pill>
                        @endif
                        <span>
                            <x-portail.pill variant="line" type="submit" name="suite" value="brouillon">{{ __('portail.bsc.actions.save') }}</x-portail.pill>
                            <x-portail.pill type="submit" name="suite" value="continuer" icon="arrow">{{ __('portail.bsc.actions.continue') }}</x-portail.pill>
                        </span>
                    </div>
                </form>
            @elseif ($step === 3)
                <div class="dc-block">
                    <h3 class="ep-label">{{ __('portail.bsc.documents.required') }}</h3>
                    <ul class="dc-checks">
                        @foreach ($requiredKinds as $kind)
                            @php($isMissing = in_array($kind, $missingKinds, true))
                            <li><span>{{ $kind->label() }}</span><x-portail.status-badge :label="__('portail.bsc.documents.'.($isMissing ? 'to_attach' : 'attached'))" :color="$isMissing ? 'wait' : 'ok'" /></li>
                        @endforeach
                        @foreach ($unspecified as $label)
                            <li><span>{{ $label }}</span></li>
                        @endforeach
                    </ul>
                </div>

                <div class="dc-block">
                    <h3 class="ep-label">{{ __('portail.bsc.documents.title') }}</h3>
                    @include('portail.app.documents.bsc-files', ['removable' => true])
                </div>

                <form method="post" action="{{ route('app.bsc.documents.store', $bsc) }}" enctype="multipart/form-data" class="dc-form" novalidate data-once x-data="portailFile({{ UploadLimit::bytes() }})">
                    @csrf
                    <fieldset class="plain dc-upload">
                        <legend class="ep-label">{{ __('portail.bsc.documents.add') }}</legend>
                        <div class="ep-form">
                            <x-portail.field name="kind" type="select" :label="__('portail.bsc.documents.kind')" :value="($missingKinds[0] ?? BscDocumentKind::Other)->value" :options="BscDocumentKind::options()" />
                            <div>
                                <x-portail.field name="file" type="file" :label="__('portail.bsc.documents.file')" :help="__('portail.bsc.documents.formats', ['limit' => UploadLimit::label()])" accept=".pdf,.jpg,.jpeg,.png" @change="check($event)" />
                                <template x-if="tooLarge"><p class="ep-err" role="alert">{{ __('portail.bsc.errors.file_too_large', ['limit' => UploadLimit::label()]) }}</p></template>
                            </div>
                        </div>
                        <x-portail.pill variant="blue" type="submit" name="suite" value="joindre" icon="plus">{{ __('portail.bsc.actions.attach') }}</x-portail.pill>
                    </fieldset>
                    <div class="dc-nav">
                        <x-portail.pill variant="line" :href="route('app.bsc.step', [$bsc, 2])">{{ __('portail.actions.previous_step') }}</x-portail.pill>
                        <x-portail.pill type="submit" name="suite" value="continuer" icon="arrow">{{ __('portail.bsc.actions.continue') }}</x-portail.pill>
                    </div>
                </form>
            @elseif ($step === 4)
                <div class="dc-block">
                    <p class="ep-h4">{{ __('portail.bsc.fees.title') }}</p>
                    <p class="ep-txt">{{ __('portail.bsc.fees.text') }}</p>
                    <ol class="dc-list">
                        @foreach (__('portail.bsc.fees.steps') as $text)<li>{{ $text }}</li>@endforeach
                    </ol>
                </div>
                <dl class="dc-dl">
                    <dt>{{ __('portail.bsc.fees.amount') }}</dt><dd>{{ $screen->fee($bsc) }}</dd>
                    <dt>{{ __('portail.bsc.fees.methods') }}</dt><dd lang="fr">[à fournir]</dd>
                </dl>
                <div class="dc-nav">
                    <x-portail.pill variant="line" :href="route('app.bsc.step', [$bsc, 3])">{{ __('portail.actions.previous_step') }}</x-portail.pill>
                    <x-portail.pill :href="route('app.bsc.step', [$bsc, 5])" icon="arrow">{{ __('portail.bsc.actions.continue') }}</x-portail.pill>
                </div>
            @else
                @if ($errors->any())
                    <div class="flash flash--error" role="alert"><ul class="dc-errors">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
                @endif
                @if ($missing)
                    <div class="db-notice">
                        <p class="ep-h4">{{ __('portail.bsc.review.missing') }}</p>
                        <ul>
                            @foreach ($missing as $number => $labels)
                                <li><a href="{{ route('app.bsc.step', [$bsc, $number]) }}">{{ __('portail.bsc.step_title', ['step' => $number, 'name' => $steps[$number - 1]]) }}</a>{{ __('portail.bsc.review.separator') }}{{ implode(', ', $labels) }}</li>
                            @endforeach
                        </ul>
                    </div>
                @else
                    <p class="ep-txt">{{ __('portail.bsc.review.text') }}</p>
                @endif
                @foreach ([1, 2] as $number)
                    <div class="dc-block">
                        <div class="dc-head"><h3 class="ep-label">{{ $steps[$number - 1] }}</h3><a href="{{ route('app.bsc.step', [$bsc, $number]) }}" class="ep-go">{{ __('portail.bsc.edit_step', ['step' => $number]) }}</a></div>
                        @include('portail.app.documents.bsc-details', ['details' => $screen->details($bsc, $number), 'todo' => true])
                    </div>
                @endforeach
                <div class="dc-block">
                    <div class="dc-head"><h3 class="ep-label">{{ $steps[2] }}</h3><a href="{{ route('app.bsc.step', [$bsc, 3]) }}" class="ep-go">{{ __('portail.bsc.edit_step', ['step' => 3]) }}</a></div>
                    @include('portail.app.documents.bsc-files', ['removable' => false])
                </div>
                @if ($blockers)
                    <div class="db-notice" id="envoi">@foreach ($blockers as $text)<p>{{ $text }}</p>@endforeach @unless ($bsc->organization->isVerified())<p><a href="{{ route('app.organization') }}#statut">{{ __('portail.organization.open') }}</a></p>@endunless</div>
                @endif
                <div class="dc-nav">
                    <x-portail.pill variant="line" :href="route('app.bsc.step', [$bsc, 4])">{{ __('portail.actions.previous_step') }}</x-portail.pill>
                    @if (! $missing && ! $blockers)
                        <form method="post" action="{{ route('app.bsc.submit', $bsc) }}" data-once>@csrf<x-portail.pill type="submit" icon="arrow">{{ __('portail.bsc.actions.'.($isComplement ? 'resubmit' : 'submit')) }}</x-portail.pill></form>
                    @else
                        <x-portail.pill variant="line" :href="route('app.bsc.show', $bsc)">{{ __('portail.bsc.actions.open') }}</x-portail.pill>
                    @endif
                </div>
            @endif
        </section>

        <aside class="dc-aside" aria-label="{{ __('portail.bsc.aside') }}">
            @if (in_array($step, [2, 3], true))
                <div class="ep-panel">
                    <h2 class="ep-label">{{ __('portail.bsc.recap_title', ['step' => $step - 1]) }}</h2>
                    @include('portail.app.documents.bsc-details', ['details' => array_filter($screen->details($bsc, $step - 1), fn (array $row) => $row['required'] || $row['value']), 'todo' => true])
                    <a href="{{ route('app.bsc.step', [$bsc, $step - 1]) }}" class="ep-go">{{ __('portail.bsc.edit_step', ['step' => $step - 1]) }}</a>
                </div>
            @endif
            <div class="ep-dark">
                <h2 class="ep-num-label">{{ __('portail.nav.help') }}</h2>
                <p class="ep-sm">{{ __('portail.bsc.tips')[$step] }}</p>
                <a href="{{ route('services.show', 'bsc') }}" class="ep-go">{{ __('portail.bsc.sheet') }}</a>
                <a href="{{ route('help') }}" class="ep-go">{{ __('portail.help.contact') }}</a>
            </div>
        </aside>
    </div>
@endsection
