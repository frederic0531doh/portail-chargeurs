{{-- Pièces d'un BSC : téléchargement signé, contrôle de l'OIC et motif de refus. `removable` : bouton Retirer, selon la policy. --}}
@if ($bsc->documents->isEmpty())
    <p class="ep-sm">{{ __('portail.bsc.documents.none') }}</p>
@else
    <ul class="dc-files">
        @foreach ($bsc->documents as $document)
            <li>
                <div>
                    <span class="dc-file"><b>{{ $document->kind->label() }}</b>
                        {{-- Avant l'envoi, aucun contrôle n'est en cours : le statut n'apporterait rien. --}}
                        @if ($bsc->status !== \App\Enums\BscStatus::Draft)<x-portail.status-badge :status="$document->status" />@endif
                    </span>
                    <span class="ep-sm dc-name">{{ $document->original_name }}</span>
                    <span class="ep-xs">{{ implode(' · ', array_filter([$document->size ? \App\Http\Controllers\Portail\Support\UploadLimit::format($document->size) : null, \App\Support\DisplayDate::format($document->created_at)])) }}</span>
                    @if (filled($document->comment) && $document->status === \App\Enums\ReviewStatus::Rejected)
                        <p class="dc-refusal">{{ __('portail.dashboard.reason', ['reason' => $document->comment]) }}</p>
                    @endif
                </div>
                <span class="dc-file-actions">
                    <a href="{{ $screen->fileUrl('app.bsc.documents.show', $bsc, document: $document) }}" class="ep-pill ep-pill--line ep-pill--sm">{{ __('portail.bsc.actions.download') }}<span class="sr-only"> {{ $document->original_name }}</span></a>
                    @if ($removable)
                        @can('delete', $document)
                            <form method="post" action="{{ route('app.bsc.documents.destroy', [$bsc, $document]) }}" data-once x-data data-question="{{ __('portail.bsc.documents.confirm', ['name' => $document->original_name]) }}" @submit="confirm($el.dataset.question) || $event.preventDefault()">
                                @csrf @method('delete')
                                <button type="submit" class="dc-remove">{{ __('portail.bsc.actions.remove') }}<span class="sr-only"> {{ $document->original_name }}</span></button>
                            </form>
                        @endcan
                    @endif
                </span>
            </li>
        @endforeach
    </ul>
@endif
