{{-- Pièces de vérification : téléchargement signé, contrôle de l'OIC, remplacement et retrait selon la policy. --}}
@php
    use App\Enums\OrganizationDocumentKind;
    use App\Enums\ReviewStatus;
    use App\Http\Controllers\Portail\Support\UploadLimit;
    use App\Http\Requests\Portail\Organization\ReplaceDocumentRequest;
    use App\Support\DisplayDate;
    use App\Support\Files\PrivateFile;

    $max = UploadLimit::bytes('organization');
    $limit = UploadLimit::label('organization');
    $tooLarge = __('portail.bsc.errors.file_too_large', ['limit' => $limit]);
    $formats = __('portail.bsc.documents.formats', ['limit' => $limit]);
@endphp
<p class="ep-sm">{{ __('portail.organization.documents.required') }} <span lang="fr">[à fournir]</span></p>
@if ($documents->isEmpty())
    <p class="ep-sm">{{ __('portail.organization.documents.none') }}</p>
@else
    <ul class="dc-files">
        @foreach ($documents as $document)
            @php
                $bag = ReplaceDocumentRequest::bag($document->uuid);
            @endphp
            <li>
                <div>
                    <span class="dc-file"><b>{{ $document->kind->label() }}</b> <x-portail.status-badge :status="$document->status" /></span>
                    <span class="ep-sm dc-name">{{ $document->original_name }}</span>
                    <span class="ep-xs">{{ implode(' · ', array_filter([$document->size ? UploadLimit::format($document->size) : null, DisplayDate::format($document->created_at)])) }}</span>
                    @if (filled($document->comment) && $document->status === ReviewStatus::Rejected)
                        <p class="dc-refusal">{{ __('portail.dashboard.reason', ['reason' => $document->comment]) }}</p>
                    @endif
                </div>
                <a href="{{ URL::temporarySignedRoute('app.organization.documents.show', now()->addMinutes(PrivateFile::LINK_MINUTES), [$organization, $document]) }}" class="ep-pill ep-pill--line ep-pill--sm">{{ __('portail.bsc.actions.download') }}<span class="sr-only"> {{ $document->original_name }}</span></a>
                @can('delete', $document)
                    <div class="og-actions">
                        <x-portail.disclosure :label="__('portail.organization.documents.replace')" :context="$document->original_name" :open="$errors->getBag($bag)->any()">
                            <form method="post" action="{{ route('app.organization.documents.replace', [$organization, $document]) }}" enctype="multipart/form-data" class="dc-form" novalidate data-once x-data="portailFile({{ $max }})">
                                @csrf
                                <div>
                                    <x-portail.field name="file" type="file" :id="'f-file-'.$document->uuid" :bag="$bag" :label="__('portail.organization.documents.new_file')" :help="$formats" accept=".pdf,.jpg,.jpeg,.png" @change="check($event)" />
                                    <template x-if="tooLarge"><p class="ep-err" role="alert">{{ $tooLarge }}</p></template>
                                </div>
                                <x-portail.pill variant="blue" type="submit" small class="og-submit">{{ __('portail.organization.documents.replace_confirm') }}</x-portail.pill>
                            </form>
                        </x-portail.disclosure>
                        <x-portail.disclosure :label="__('portail.bsc.actions.remove')" :context="$document->original_name" danger>
                            <p class="ep-sm">{{ __('portail.organization.documents.remove_text') }}</p>
                            <form method="post" action="{{ route('app.organization.documents.destroy', [$organization, $document]) }}" data-once>
                                @csrf @method('delete')
                                <x-portail.pill variant="line" type="submit" small>{{ __('portail.organization.documents.remove_confirm') }}</x-portail.pill>
                            </form>
                        </x-portail.disclosure>
                    </div>
                @endcan
                @if ($can['can_add_document'] && $document->status === ReviewStatus::Accepted)
                    <p class="ep-xs og-actions">{{ __('portail.organization.documents.locked') }}</p>
                @endif
            </li>
        @endforeach
    </ul>
@endif

@if ($can['can_add_document'])
    <form method="post" action="{{ route('app.organization.documents.store', $organization) }}" enctype="multipart/form-data" class="dc-form" novalidate data-once x-data="portailFile({{ $max }})">
        @csrf
        <fieldset class="plain dc-upload">
            <legend class="ep-label">{{ __('portail.bsc.documents.add') }}</legend>
            <div class="ep-form">
                <x-portail.field name="kind" type="select" bag="document" :label="__('portail.bsc.documents.kind')" :options="OrganizationDocumentKind::options()" />
                <div>
                    <x-portail.field name="file" type="file" bag="document" :label="__('portail.bsc.documents.file')" :help="$formats" accept=".pdf,.jpg,.jpeg,.png" @change="check($event)" />
                    <template x-if="tooLarge"><p class="ep-err" role="alert">{{ $tooLarge }}</p></template>
                </div>
            </div>
            <x-portail.pill variant="blue" type="submit" icon="plus">{{ __('portail.bsc.actions.attach') }}</x-portail.pill>
        </fieldset>
    </form>
@else
    <p class="ep-sm">{{ __('portail.organization.documents.suspended') }}</p>
@endif
