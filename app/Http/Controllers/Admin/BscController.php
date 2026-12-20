<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Bsc\AssignBscRequest;
use App\Actions\Bsc\CorrectBscFees;
use App\Actions\Bsc\RejectBscRequest;
use App\Actions\Bsc\RequestBscComplement;
use App\Actions\Bsc\ResendBscToGuce;
use App\Actions\Bsc\RetryBscPdf;
use App\Actions\Bsc\ReviewBscDocument;
use App\Actions\Bsc\TakeBscRequest;
use App\Actions\Bsc\ValidateBscRequest;
use App\Enums\BscDocumentKind;
use App\Enums\BscFeeDecision;
use App\Enums\BscStatus;
use App\Enums\GuceStatus;
use App\Enums\ReviewStatus;
use App\Exceptions\PortailException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BscFeeRequest;
use App\Http\Requests\Admin\CorrectBscFeeRequest;
use App\Http\Requests\Admin\ReasonRequest;
use App\Models\ActivityLog;
use App\Models\BscDocument;
use App\Models\BscRequest;
use App\Models\StatusHistory;
use App\Models\User;
use App\Support\Admin\Attachment;
use App\Support\Admin\BscEvent;
use App\Support\Admin\BscQueue;
use App\Support\Admin\QueueCounts;
use App\Support\Admin\RecordAction;
use App\Support\Admin\TableSort;
use App\Support\Bsc\RequiredDocuments;
use App\Support\DisplayDate;
use App\Support\Files\PrivateFile;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Instruction des BSC. Chaque décision appelle l'action métier (App\Actions\Bsc). */
class BscController extends Controller
{
    private const PER_PAGE = 25;

    public function index(Request $request): View
    {
        $user = $request->user();
        $sort = TableSort::from($request, ['reference', 'eta', 'sent_at'], 'sent_at');
        $filter = fn (string $key) => is_string($value = $request->query($key)) ? trim($value) : '';
        $agent = $filter('agent');
        $statuses = array_values(array_filter(BscStatus::cases(), fn (BscStatus $case) => $case !== BscStatus::Draft));
        $status = BscStatus::tryFrom($filter('statut'));
        $status = in_array($status, $statuses, true) ? $status : null;

        $filtered = fn () => BscQueue::received()
            ->when($filter('q') !== '', fn (Builder $query) => BscQueue::search($query, $filter('q')))
            ->when($agent !== '', fn (Builder $query) => BscQueue::forAgent($query, $agent, $user));

        $requests = BscQueue::withSentAt($filtered())->with(['organization', 'assignee'])
            ->withCount(['documents as documents_to_review_count' => fn (Builder $query) => $query->where('status', ReviewStatus::Pending)])
            ->when($status, fn (Builder $query) => $query->where('status', $status))
            ->when($sort->column === 'sent_at', BscQueue::toInstructFirst(...));

        return view('admin.bsc.index', [
            'requests' => $sort->apply($requests)->paginate(self::PER_PAGE),
            'sort' => $sort,
            'statuses' => $statuses,
            'status' => $status,
            'counts' => $filtered()->toBase()->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status')->all(),
            'agent' => $agent,
            'agents' => [
                BscQueue::MINE => 'Mes dossiers',
                BscQueue::UNASSIGNED => 'Sans instructeur',
                // Avec les anciens instructeurs : leurs dossiers sont à confier à un autre.
                ...User::query()->whereIn('id', AssignBscRequest::officers()->select('id'))
                    ->orWhereIn('id', BscQueue::received()->whereNotNull('assigned_to')->select('assigned_to'))
                    ->orderBy('name')->get(['id', 'uuid', 'name', 'is_active'])
                    ->mapWithKeys(fn (User $officer) => [$officer->uuid => $officer->name.($officer->is_active ? '' : ' (compte désactivé)')]),
            ],
            'mine' => BscRequest::query()->where('assigned_to', $user->getKey())->whereIn('status', AssignBscRequest::OPEN)->count(),
        ]);
    }

    public function show(Request $request, string $bsc, RequiredDocuments $required): View
    {
        $user = $request->user();
        $bsc = $this->find($bsc);
        $bsc->load([
            'organization', 'creator', 'assignee', 'validator', 'feeDecider', 'documents.reviewer', 'statusHistories.user',
            'payments' => fn ($query) => $query->latest('id'),
        ]);
        $complement = $this->complement($bsc);
        $blocker = $bsc->status === BscStatus::InReview ? $this->blocker($bsc, $required) : null;
        $colleague = $bsc->assignee !== null && ! $bsc->assignee->is($user) ? $bsc->assignee : null;
        $kinds = $bsc->documents()->withTrashed()->get(['id', 'kind'])->pluck('kind', 'id');
        $events = $this->events($bsc, $kinds->keys()->all());
        $next = BscQueue::after($bsc, $user);
        $hasPdf = $bsc->status === BscStatus::Validated && PrivateFile::exists($bsc->pdf_path);

        return view('admin.bsc.show', [
            'bsc' => $bsc,
            'complement' => $complement,
            'blocker' => $blocker,
            'colleague' => $colleague,
            'attachments' => $bsc->documents->map(fn (BscDocument $document) => $this->attachment($bsc, $document, $complement))->all(),
            'unspecified' => $required->unspecified(),
            'source' => $this->source($bsc),
            'copies' => $this->copies($bsc),
            'actions' => $this->decisions($bsc, $blocker !== null, $colleague),
            'assignment' => $this->assignment($bsc, $user),
            'delivery' => $this->delivery($bsc, $hasPdf),
            'hasPdf' => $hasPdf,
            'pdfFailed' => $bsc->status === BscStatus::Validated && ! $hasPdf && $this->pdfFailed($bsc),
            'next' => $next ? route('admin.bsc.show', $next) : null,
            'events' => $events,
            'kinds' => $kinds,
            'agentNames' => User::query()->whereIn('uuid', collect($events->items())->map(fn (ActivityLog $log) => $log->changes['agent'] ?? null)->filter(fn (mixed $value) => is_string($value)))
                ->pluck('name', 'uuid')->all(),
        ]);
    }

    /** Document PDF du BSC validé. */
    public function document(string $bsc): StreamedResponse
    {
        $bsc = $this->find($bsc);
        Gate::authorize('view', $bsc);
        abort_unless($bsc->status === BscStatus::Validated, 404);

        return PrivateFile::download($bsc->pdf_path, "{$bsc->reference}.pdf");
    }

    public function take(Request $request, string $bsc, TakeBscRequest $action): RedirectResponse
    {
        return $this->run($bsc, fn (BscRequest $bsc) => $action->handle($bsc, $request->user()),
            fn (BscRequest $bsc) => "Dossier {$bsc->reference} pris en charge : il vous est confié.");
    }

    public function assign(Request $request, string $bsc, AssignBscRequest $action): RedirectResponse
    {
        $uuid = $request->input('agent');
        $agent = is_string($uuid) ? AssignBscRequest::officers()->where('uuid', $uuid)->first() : null;

        if ($agent === null) {
            throw ValidationException::withMessages(['agent' => __('domain.bsc_agent_invalid')]);
        }

        return $this->run($bsc, fn (BscRequest $bsc) => $action->handle($bsc, $request->user(), $agent),
            fn (BscRequest $bsc) => "Dossier {$bsc->reference} confié à {$agent->name}.");
    }

    public function requestComplement(ReasonRequest $request, string $bsc, RequestBscComplement $action): RedirectResponse
    {
        return $this->run($bsc, fn (BscRequest $bsc) => $action->handle($bsc, $request->user(), $request->reason()),
            fn (BscRequest $bsc) => "Complément demandé pour {$bsc->reference}. Les membres de la structure en sont prévenus, avec le motif.");
    }

    public function reject(ReasonRequest $request, string $bsc, RejectBscRequest $action): RedirectResponse
    {
        return $this->run($bsc, fn (BscRequest $bsc) => $action->handle($bsc, $request->user(), $request->reason()),
            fn (BscRequest $bsc) => "Demande {$bsc->reference} refusée. Les membres de la structure en sont prévenus, avec le motif.");
    }

    public function approve(BscFeeRequest $request, string $bsc, ValidateBscRequest $action): RedirectResponse
    {
        return $this->run($bsc, fn (BscRequest $bsc) => $action->handle($bsc, $request->user(), $request->decision(), $request->amount()),
            fn (BscRequest $bsc) => ($request->decision() === BscFeeDecision::Charged
                ? "Demande {$bsc->reference} acceptée : ".Money::xof($request->amount()).' à payer.'
                : "BSC {$bsc->reference} validé, sans frais.").' Les membres de la structure en sont prévenus.');
    }

    public function correctFees(CorrectBscFeeRequest $request, string $bsc, CorrectBscFees $action): RedirectResponse
    {
        return $this->run($bsc,
            fn (BscRequest $bsc) => $action->handle($bsc, $request->user(), $request->currentAmount(), $request->decision(), $request->amount(), $request->reason()),
            fn (BscRequest $bsc) => ($request->decision() === BscFeeDecision::Charged
                ? "Montant de {$bsc->reference} corrigé : ".Money::xof($request->amount()).' à payer.'
                : "BSC {$bsc->reference} validé, sans frais.").' Les membres de la structure en sont prévenus, sans le motif.');
    }

    public function retryPdf(Request $request, string $bsc, RetryBscPdf $action): RedirectResponse
    {
        return $this->run($bsc, fn (BscRequest $bsc) => $action->handle($bsc, $request->user()),
            fn (BscRequest $bsc) => "Préparation du document {$bsc->reference} relancée. Rechargez la page dans un instant.");
    }

    public function resendToGuce(Request $request, string $bsc, ResendBscToGuce $action): RedirectResponse
    {
        return $this->run($bsc, fn (BscRequest $bsc) => $action->handle($bsc, $request->user()),
            fn (BscRequest $bsc) => "Transmission de {$bsc->reference} au GUCE relancée. Rechargez la page pour en voir le résultat.");
    }

    public function acceptDocument(Request $request, string $bsc, string $document, ReviewBscDocument $action): RedirectResponse
    {
        return $this->reviewDocument($bsc, $document, 'acceptée.',
            fn (BscDocument $document) => $action->handle($document, $request->user(), ReviewStatus::Accepted));
    }

    public function rejectDocument(ReasonRequest $request, string $bsc, string $document, ReviewBscDocument $action): RedirectResponse
    {
        return $this->reviewDocument($bsc, $document, 'refusée. Le motif est visible dans le dossier du chargeur, sans message envoyé.',
            fn (BscDocument $document) => $action->handle($document, $request->user(), ReviewStatus::Rejected, $request->reason()));
    }

    /** @param  callable(BscDocument): mixed  $review */
    private function reviewDocument(string $bsc, string $document, string $result, callable $review): RedirectResponse
    {
        $document = $this->find($bsc)->documents()->withTrashed()->where('uuid', $document)->firstOrFail();

        if ($document->trashed()) {
            return redirect()->route('admin.bsc.show', $bsc)
                ->with('error', 'Le chargeur a retiré cette pièce entre-temps. Contrôlez les pièces affichées.');
        }

        return $this->run($bsc, fn () => $review($document), fn () => "Pièce « {$document->kind->label()} » {$result}");
    }

    /**
     * Un refus du domaine (décision déjà prise, montant modifié…) ramène à la fiche, relue, avec son message.
     *
     * @param  callable(BscRequest): mixed  $action
     * @param  callable(BscRequest): string  $success
     */
    private function run(string $uuid, callable $action, callable $success): RedirectResponse
    {
        $bsc = $this->find($uuid);
        $response = redirect()->route('admin.bsc.show', $bsc);

        try {
            $action($bsc);
        } catch (PortailException $e) {
            return $response->with('error', $e->getMessage());
        }

        Cache::forget(QueueCounts::CACHE_KEY);

        return $response->with('success', $success($bsc));
    }

    private function find(string $uuid): BscRequest
    {
        return BscQueue::withSentAt(BscQueue::received())->where('uuid', $uuid)->firstOrFail();
    }

    /**
     * Dernier complément demandé, une fois le dossier renvoyé par le chargeur.
     *
     * @return array{at: CarbonInterface, reason: ?string, fields: list<string>}|null
     */
    private function complement(BscRequest $bsc): ?array
    {
        $request = in_array($bsc->status, BscQueue::TO_INSTRUCT, true)
            ? $bsc->statusHistories->first(fn (StatusHistory $history) => $history->to === BscStatus::Incomplete->value)
            : null;

        return $request === null ? null : [
            'at' => $request->created_at,
            'reason' => $request->comment,
            'fields' => ActivityLog::query()->whereMorphedTo('subject', $bsc)->where('action', BscEvent::Updated)
                ->where('created_at', '>=', $request->created_at)->get()
                ->flatMap(fn (ActivityLog $log) => (array) ($log->changes['fields'] ?? []))->filter(fn (mixed $value) => is_string($value))->unique()->values()->all(),
        ];
    }

    /** Ce que ValidateBscRequest refuserait, dit avant le clic. L'action refait toujours le contrôle. */
    private function blocker(BscRequest $bsc, RequiredDocuments $required): ?string
    {
        $pending = $bsc->documents->filter(fn (BscDocument $document) => $document->status === ReviewStatus::Pending);
        $missing = array_filter($required->notAccepted($bsc), fn (BscDocumentKind $kind) => ! $pending->contains(fn (BscDocument $document) => $document->kind === $kind));
        $names = implode(', ', array_map(fn (BscDocumentKind $kind) => $kind->label(), $missing));
        $reasons = array_filter([
            match ($pending->count()) {
                0 => null,
                1 => "1\u{00A0}pièce reste à contrôler.",
                default => $pending->count()."\u{00A0}pièces restent à contrôler.",
            },
            $missing === [] ? null : "Pièce exigée refusée ou absente : {$names}. Demandez un complément au chargeur.",
        ]);

        return $reasons === [] ? null : 'Validation impossible pour le moment. '.implode(' ', $reasons);
    }

    /** Dossier refusé dont cette demande est issue (DuplicateBscRequest). */
    private function source(BscRequest $bsc): ?BscRequest
    {
        $reference = ActivityLog::query()->whereMorphedTo('subject', $bsc)->where('action', BscEvent::Created)->first()?->changes['copied_from'] ?? null;

        return is_string($reference)
            ? BscQueue::received()->where(['organization_id' => $bsc->organization_id, 'reference' => $reference])->first()
            : null;
    }

    /** @return Collection<int, BscRequest> demandes refaites à partir de ce dossier refusé, et envoyées à l'OIC */
    private function copies(BscRequest $bsc): Collection
    {
        return $bsc->status !== BscStatus::Rejected ? new Collection
            : BscQueue::received()->where('organization_id', $bsc->organization_id)
                ->whereIn('id', ActivityLog::query()->select('subject_id')->where('subject_type', $bsc->getMorphClass())
                    ->where('action', BscEvent::Created)->where('changes->copied_from', $bsc->reference))
                ->oldest('id')->get();
    }

    private function pdfFailed(BscRequest $bsc): bool
    {
        return ActivityLog::query()->whereMorphedTo('subject', $bsc)
            ->whereIn('action', [BscEvent::PdfGenerated, BscEvent::PdfFailed])->latest('id')->value('action') === BscEvent::PdfFailed->value;
    }

    /**
     * Journal depuis l'envoi : la préparation du brouillon par le chargeur n'est pas montrée.
     *
     * @param  list<int>  $documents
     */
    private function events(BscRequest $bsc, array $documents): LengthAwarePaginator
    {
        return ActivityLog::query()->with('user')->whereIn('action', BscEvent::cases())
            ->where(fn (Builder $query) => $query->whereMorphedTo('subject', $bsc)
                ->orWhere(fn (Builder $query) => $query->where('subject_type', (new BscDocument)->getMorphClass())->whereIn('subject_id', $documents)))
            ->when($bsc->submitted_at, fn (Builder $query, CarbonInterface $sent) => $query
                ->where(fn (Builder $query) => $query->where('created_at', '>=', $sent)->orWhere('action', BscEvent::Created)))
            ->latest('id')->paginate(self::PER_PAGE);
    }

    /** @param  array{at: CarbonInterface, reason: ?string, fields: list<string>}|null  $complement */
    private function attachment(BscRequest $bsc, BscDocument $document, ?array $complement): Attachment
    {
        $route = ['bsc' => $bsc->uuid, 'document' => $document->uuid];
        $date = fn (CarbonInterface $at) => DisplayDate::format($at, 'DD/MM/YYYY HH:mm');
        $note = 'Ajoutée le '.$date($document->created_at).'.';

        if ($document->reviewed_at !== null) {
            $outdated = $complement !== null && $complement['fields'] !== [] && $document->reviewed_at->lessThan($complement['at']);
            $note .= ' Contrôlée le '.$date($document->reviewed_at).' par '.($document->reviewer?->name ?? 'un compte supprimé')
                .($outdated ? ', avant la modification des informations : à relire.' : '.');
        }

        return Attachment::fromModel($document, [
            RecordAction::transition("accept-{$document->uuid}", 'Accepter', route('admin.bsc.documents.accept', $route), $document, 'review', ReviewStatus::Accepted, 'success'),
            RecordAction::transition("reject-{$document->uuid}", 'Refuser', route('admin.bsc.documents.reject', $route), $document, 'review', ReviewStatus::Rejected, 'error', reason: true,
                confirm: "Pièce « {$document->kind->label()} » ({$document->original_name}). Le dossier reste en traitement : demandez ensuite un complément si le chargeur doit la remplacer.",
                reasonHint: 'visible par le chargeur',
                reasonHelp: 'Ce texte s’affiche aussitôt sous la pièce, dans le dossier de tous les membres de la structure. Aucun message ne leur est envoyé. N’y mettez aucune note interne.'),
        ], $note);
    }

    /** @return list<RecordAction> */
    private function decisions(BscRequest $bsc, bool $blocked, ?User $colleague): array
    {
        $help = 'Ce texte est envoyé par e-mail et dans le portail à tous les membres actifs de la structure, et reste visible dans leur dossier. N’y mettez aucune note interne.';
        $warning = $colleague ? "Ce dossier est confié à {$colleague->name}. Vous pouvez décider à sa place." : null;

        return [
            RecordAction::transition('take', 'Prendre en charge', route('admin.bsc.take', $bsc), $bsc, 'take', BscStatus::InReview,
                warning: $colleague ? "Ce dossier est confié à {$colleague->name}. Si vous continuez, il vous sera confié." : null),
            ...$blocked ? [] : [RecordAction::transition('validate', 'Valider la demande', route('admin.bsc.validate', $bsc), $bsc, 'validate', BscStatus::Validated, 'success',
                confirm: 'Décidez des frais de ce dossier. Votre choix est inscrit au journal, et les membres de la structure en sont prévenus.',
                from: [BscStatus::InReview], warning: $warning, form: 'admin.bsc.fee-fields')],
            RecordAction::transition('complement', 'Demander un complément', route('admin.bsc.complement', $bsc), $bsc, 'requestComplement', BscStatus::Incomplete, 'warning', reason: true,
                confirm: 'Le dossier repasse au chargeur, qui peut corriger ses informations et joindre des pièces, puis le renvoyer. Dites-lui ce qu’il doit compléter.',
                reasonHelp: $help, warning: $warning),
            RecordAction::transition('reject', 'Refuser la demande', route('admin.bsc.reject', $bsc), $bsc, 'reject', BscStatus::Rejected, 'error', reason: true,
                confirm: 'Le refus est définitif pour ce dossier. Le chargeur pourra refaire une demande à partir de ses informations.',
                reasonHelp: $help, warning: $warning),
            RecordAction::transition('correct-fees', 'Corriger le montant', route('admin.bsc.fees', $bsc), $bsc, 'correctFees', BscStatus::Validated, reason: true,
                confirm: ($bsc->amount_xof === null ? 'Aucun montant n’est enregistré.' : 'Montant actuel : '.Money::xof((int) $bsc->amount_xof).'.')
                    .' Un paiement en attente sera annulé, et les membres de la structure prévenus de la nouvelle décision.',
                from: [BscStatus::AwaitingPayment], reasonHint: 'interne, non montré au chargeur',
                reasonHelp: 'Ce texte reste dans le journal de l’administration. N’y mettez aucune donnée personnelle.',
                warning: $warning, fields: ['current_amount_xof' => (string) $bsc->amount_xof], form: 'admin.bsc.fee-fields'),
        ];
    }

    /** @return list<RecordAction> */
    private function assignment(BscRequest $bsc, User $user): array
    {
        if (! in_array($bsc->status, AssignBscRequest::OPEN, true)) {
            return [];
        }

        $officers = AssignBscRequest::officers()
            ->when($bsc->assigned_to, fn (Builder $query, int $current) => $query->whereKeyNot($current))
            ->orderBy('name')->get(['id', 'uuid', 'name'])
            ->mapWithKeys(fn (User $officer) => [$officer->uuid => $officer->name.($officer->is($user) ? ' (vous)' : '')])->all();

        return $officers === [] ? [] : [
            RecordAction::permitted('assign', $bsc->assigned_to ? 'Confier à un autre agent' : 'Confier à un agent', route('admin.bsc.assign', $bsc), $bsc, 'assign',
                confirm: 'Le statut du dossier ne change pas. Le portail ne prévient pas l’agent : il trouvera le dossier dans « Mes dossiers assignés ».',
                form: 'admin.bsc.agent-field', formData: ['officers' => $officers]),
        ];
    }

    /** @return list<RecordAction> */
    private function delivery(BscRequest $bsc, bool $hasPdf): array
    {
        return [
            ...$bsc->status === BscStatus::Validated && ! $hasPdf
                ? [RecordAction::permitted('retry-pdf', 'Relancer la préparation du PDF', route('admin.bsc.pdf.retry', $bsc), $bsc, 'retryDelivery')] : [],
            ...$bsc->guce_status === GuceStatus::Failed
                ? [RecordAction::permitted('resend-guce', 'Relancer la transmission au GUCE', route('admin.bsc.guce.resend', $bsc), $bsc, 'retryDelivery')] : [],
        ];
    }
}
