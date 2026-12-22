{{--
    App-ServicesTerrain.dc.html : un onglet par service (une page chacun), formulaire du service, encadrés de droite et
    historique des demandes de la structure active. Sert aussi à modifier un brouillon (`fieldRequest` existe alors en
    base) : le type ne change pas. Le bouton orange enregistre puis envoie à l'OIC (SubmitFieldRequest refait le contrôle
    complet) ; sans ce droit, le brouillon attend le titulaire ou un gestionnaire.
--}}
@php
    use App\Http\Controllers\Portail\Support\BscScreen;
    use App\Http\Controllers\Portail\Support\FieldScreen;

    $isNew = ! $fieldRequest->exists;
    $copy = __('portail.field.types.'.$type->value);
    $tabLinks = collect($types)->mapWithKeys(fn (string $icon, string $key) => [$key => [
        'label' => __('portail.field_tabs.'.$key),
        'href' => route('app.field.index', $key),
    ]])->all();
    $linkError = $errors->first('details.convoy_uuid') ?: $errors->first('details.dut_uuid');
    $firstError = $errors->keys()[0] ?? '';
@endphp
@extends('layouts.portail-app', ['active' => $types[$segment], 'title' => $isNew ? __('portail.field_tabs.'.$segment) : $fieldRequest->reference])

@section('content')
    <div class="fd">
        <div class="fd-head">
            <div class="fd-intro">
                <span class="mx-eyebrow">{{ __('portail.footer.field') }}</span>
                <h1 class="ep-h2 fd-title">{{ __('portail.app.field') }}</h1>
            </div>
            <x-portail.tabs :label="__('portail.field.tabs')" :active="$segment" :tabs="$tabLinks" />
        </div>

        @unless ($isNew)<x-portail.other-organization :file="$fieldRequest" />@endunless

        @if ($canDraft && ! $canSubmit)
            @foreach ($blockers as $text)<p class="flash" role="status">{{ $text }}</p>@endforeach
        @endif

        <div class="fd-grid">
            <form method="post" action="{{ $isNew ? route('app.field.store', $segment) : route('app.field.update', $fieldRequest) }}" class="ep-card fd-form" novalidate data-once aria-labelledby="titre-demande">
                @csrf
                @if ($isNew)
                    <x-portail.creation-fields />
                @else
                    @method('put')
                @endif

                <div class="fd-form-head">
                    <span class="pt-ic"><x-portail.icon :name="$types[$segment]" /></span>
                    <span class="fd-form-title">
                        <h2 class="ep-h3" id="titre-demande">{{ $isNew ? $copy['form_title'] : __('portail.field.edit_title', ['reference' => $fieldRequest->reference]) }}</h2>
                        <span class="ep-sm">{{ $copy['lead'] }}</span>
                    </span>
                    @unless ($isNew)<span class="st st--draft fd-saved">{{ BscScreen::saved($fieldRequest) }}</span>@endunless
                </div>

                @if ($errors->any())
                    <p class="flash flash--error" role="alert">{{ __('portail.bsc.errors.summary') }}</p>
                @endif

                <div class="ep-form">
                    @foreach ($inputs as $input)
                        @if ($input['key'] === 'escort_link')
                            {{-- Un seul choix à l'écran, deux liens pour le domaine : erreurs de details.convoy_uuid et details.dut_uuid. --}}
                            @php($current = old('escort_link', $values['escort_link'] ?? ''))
                            <div @class(['ep-field', 'full' => $input['full']])>
                                <label for="f-escort-link">{{ $input['label'] }}</label>
                                <select id="f-escort-link" name="escort_link" class="ep-in" @if ($linkError) aria-invalid="true" aria-describedby="f-escort-link-erreur" @endif @if (str_starts_with($firstError, 'details.convoy_uuid') || str_starts_with($firstError, 'details.dut_uuid')) autofocus @endif>
                                    @foreach ($input['options'] as $optionValue => $optionLabel)
                                        <option value="{{ $optionValue }}" @selected((string) $optionValue === (string) $current)>{{ $optionLabel }}</option>
                                    @endforeach
                                </select>
                                @if ($linkError)<p class="ep-err" id="f-escort-link-erreur">{{ $linkError }}</p>@endif
                            </div>
                        @else
                            <x-portail.field
                                :name="$input['name']"
                                :type="$input['type']"
                                :label="$input['label']"
                                :value="$values[$input['key']] ?? null"
                                :options="$input['options']"
                                :placeholder="$input['placeholder']"
                                :required="$input['required']"
                                :full="$input['full']"
                                :attributes="new \Illuminate\View\ComponentAttributeBag($input['attributes'])"
                            />
                        @endif
                    @endforeach
                </div>
                @if ($type === \App\Enums\FieldRequestType::Parking && count($inputs[0]['options']) === 1)
                    <p class="ep-sm">{{ __('portail.field.side.no_parking') }}</p>
                @endif
                <p class="ep-xs">{{ __('portail.field.required_note') }}</p>

                @if ($canDraft)
                    <div class="fd-actions">
                        @unless ($isNew)
                            <x-portail.pill variant="ghost" :href="route('app.field.show', $fieldRequest)">{{ __('portail.actions.back') }}</x-portail.pill>
                        @endunless
                        <x-portail.pill :variant="$canSubmit ? 'line' : 'dark'" type="submit" name="suite" value="brouillon">{{ __('portail.field.actions.save') }}</x-portail.pill>
                        @if ($canSubmit)
                            <x-portail.pill type="submit" name="suite" value="envoyer" icon="arrow">{{ $copy['cta'] }}</x-portail.pill>
                        @endif
                    </div>
                @else
                    @foreach ($blockers as $text)<p class="dc-blocked">{{ $text }}</p>@endforeach
                @endif
            </form>

            <aside class="fd-side" aria-label="{{ __('portail.field.good_to_know') }}">
                @foreach ($side as $box)
                    <div class="ep-card fd-box">
                        <span class="fd-box-head"><span class="ep-h4">{{ $box['title'] }}</span>@if ($box['status'])<x-portail.status-badge :label="$box['status']['label']" :color="$box['status']['color']" />@endif</span>
                        <span class="ep-sm">{{ $box['text'] }}</span>
                        @if ($box['percent'] !== null)<span class="bar"><i style="width: {{ $box['percent'] }}%"></i></span>@endif
                    </div>
                @endforeach
                <div class="ep-panel fd-tips">
                    <span class="ep-label">{{ __('portail.field.good_to_know') }}</span>
                    <ul class="ep-list">@foreach ($copy['tips'] as $tip)<li>{{ $tip }}</li>@endforeach</ul>
                    <a href="{{ route('services.show', FieldScreen::SHEETS[$type->value]) }}" class="ep-go">{{ __('portail.field.sheet') }}</a>
                </div>
            </aside>
        </div>

        <section class="ep-card fd-history" aria-labelledby="historique">
            <h2 class="ep-h3" id="historique">{{ __('portail.app.history') }}</h2>
            @if ($list->isNotEmpty())
                <x-portail.data-table min-width="760px" :caption="__('portail.app.history')" :columns="[__('portail.table.reference') => '18%', __('portail.table.service') => '12%', __('portail.table.subject') => '34%', __('portail.table.wanted') => '16%', __('portail.table.status') => '20%']">
                    @foreach ($list as $item)
                        <tr>
                            <td class="ref"><a href="{{ route('app.field.show', $item) }}">{{ $item->reference }}</a></td>
                            <td><span class="pt-sig" title="{{ $item->type->label() }}">{{ FieldScreen::SIGNS[$item->type->value] }}</span></td>
                            <td>{{ FieldScreen::subject($item) }}</td>
                            <td>{{ FieldScreen::wanted($item) ?? '—' }}</td>
                            <td><x-portail.status-badge :status="$item->status" /></td>
                        </tr>
                    @endforeach
                </x-portail.data-table>
                <x-portail.pagination :paginator="$list" :label="__('portail.field.pages')" />
            @else
                <x-portail.empty-state :icon="$types[$segment]" :title="__('portail.field.history_empty')" :text="__('portail.field.history_empty_text')" />
            @endif
        </section>
    </div>
@endsection
