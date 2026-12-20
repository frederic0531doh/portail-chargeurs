<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Organization\ReactivateOrganization;
use App\Actions\Organization\RejectOrganization;
use App\Actions\Organization\ReviewOrganizationDocument;
use App\Actions\Organization\SuspendOrganization;
use App\Actions\Organization\VerifyOrganization;
use App\Enums\BscStatus;
use App\Enums\DutStatus;
use App\Enums\FieldRequestStatus;
use App\Enums\FreightOfferStatus;
use App\Enums\OrganizationRole;
use App\Enums\ReviewStatus;
use App\Enums\VerificationStatus;
use App\Exceptions\PortailException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReasonRequest;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\OrganizationDocument;
use App\Models\User;
use App\Support\Admin\Attachment;
use App\Support\Admin\OrganizationEvent;
use App\Support\Admin\OrganizationQueue;
use App\Support\Admin\OrganizationReopening;
use App\Support\Admin\QueueCounts;
use App\Support\Admin\RecordAction;
use App\Support\Admin\TableSort;
use App\Support\DisplayDate;
use App\Support\Organization\VerificationBlocker;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Comptes et structures des chargeurs. Chaque décision appelle l'action métier (App\Actions\Organization). */
class OrganizationController extends Controller
{
    private const PER_PAGE = 25;

    /** Valeur du filtre `?pieces=`. */
    private const TO_REVIEW = 'a-controler';

    public function index(Request $request): View
    {
        $sort = TableSort::from($request, ['legal_name', 'waiting_since', 'created_at'], 'waiting_since');
        $filter = fn (string $key) => is_string($value = $request->query($key)) ? trim($value) : '';
        $status = VerificationStatus::tryFrom($filter('statut'));
        $toReview = $filter('pieces') === self::TO_REVIEW;

        $organizations = OrganizationQueue::query()
            ->withCount(['documents', 'documents as documents_to_review_count' => fn (Builder $query) => $query->where('status', ReviewStatus::Pending)])
            ->when($filter('q') !== '', fn (Builder $query) => $this->search($query, $filter('q')))
            ->when($status, fn (Builder $query) => $query->where('verification_status', $status))
            ->when($toReview, OrganizationQueue::withDocumentsToReview(...))
            ->when($sort->column === 'waiting_since', OrganizationQueue::pendingFirst(...));

        return view('admin.organizations.index', [
            'organizations' => $sort->apply($organizations)->paginate(self::PER_PAGE),
            'sort' => $sort,
            'status' => $status,
            'pieces' => $toReview ? self::TO_REVIEW : null,
            'piecesOptions' => [self::TO_REVIEW => 'À contrôler'],
            'counts' => Organization::query()->toBase()->groupBy('verification_status')
                ->selectRaw('verification_status, count(*) as total')->pluck('total', 'verification_status')->all(),
            'verifiedToReview' => OrganizationQueue::withDocumentsToReview(Organization::query())
                ->where('verification_status', VerificationStatus::Verified)->count(),
            'verifiedToReviewUrl' => route('admin.organizations.index', ['statut' => VerificationStatus::Verified->value, 'pieces' => self::TO_REVIEW]),
        ]);
    }

    public function show(string $organization): View
    {
        $organization = $this->find($organization);
        $organization->load(['documents.reviewer', 'statusHistories.user', 'verifier', 'members']);
        $reopening = OrganizationReopening::of($organization);
        $blocker = $organization->verification_status === VerificationStatus::Pending ? VerificationBlocker::for($organization) : null;
        $next = OrganizationQueue::after($organization);
        $kinds = $organization->documents()->withTrashed()->get(['id', 'kind'])->pluck('kind', 'id');
        $roles = OrganizationRole::cases();

        return view('admin.organizations.show', [
            'organization' => $organization,
            'reopening' => $reopening,
            'blocker' => $blocker?->getMessage(),
            'attachments' => $organization->documents->map(fn (OrganizationDocument $document) => $this->attachment($organization, $document, $reopening))->all(),
            'toReview' => $organization->documents->filter(fn (OrganizationDocument $document) => $document->status === ReviewStatus::Pending && $document->isReviewable())->count(),
            'members' => $organization->members->sortBy(fn (User $member) => [array_search($member->membership->role, $roles, true), $member->name])->values(),
            // L'empreinte du jeton n'est même pas lue.
            'invitations' => $organization->invitations()->select(['id', 'organization_id', 'email', 'role', 'expires_at'])
                ->unanswered()->where('expires_at', '>', now())->oldest('expires_at')->get(),
            'files' => $this->files($organization),
            'actions' => $this->actions($organization, $blocker !== null, $reopening),
            'next' => $next ? route('admin.organizations.show', $next) : null,
            'kinds' => $kinds,
            'memberNames' => $organization->members->pluck('name', 'uuid')->all(),
            'events' => ActivityLog::query()->with('user')->whereIn('action', OrganizationEvent::cases())
                ->where(fn (Builder $query) => $query->whereMorphedTo('subject', $organization)
                    ->orWhere(fn (Builder $query) => $query->where('subject_type', (new OrganizationDocument)->getMorphClass())->whereIn('subject_id', $kinds->keys())))
                ->latest('id')->paginate(self::PER_PAGE),
        ]);
    }

    public function verify(Request $request, string $organization, VerifyOrganization $action): RedirectResponse
    {
        $organization = $this->find($organization);
        $fingerprint = $request->input('fingerprint');

        // Empreinte absente : chaîne vide, donc refusée. Null désactiverait le contrôle.
        return $this->run($organization, fn () => $action->handle($organization, $request->user(), is_string($fingerprint) ? $fingerprint : ''),
            "Structure « {$organization->legal_name} » vérifiée. Ses membres en sont prévenus.");
    }

    public function reject(ReasonRequest $request, string $organization, RejectOrganization $action): RedirectResponse
    {
        $organization = $this->find($organization);

        return $this->run($organization, fn () => $action->handle($organization, $request->user(), $request->reason()),
            "Structure « {$organization->legal_name} » refusée. Ses membres en sont prévenus, avec le motif.");
    }

    public function suspend(ReasonRequest $request, string $organization, SuspendOrganization $action): RedirectResponse
    {
        $organization = $this->find($organization);

        return $this->run($organization, fn () => $action->handle($organization, $request->user(), $request->reason()),
            "Structure « {$organization->legal_name} » suspendue. Ses membres en sont prévenus, avec le motif.");
    }

    public function reactivate(Request $request, string $organization, ReactivateOrganization $action): RedirectResponse
    {
        $organization = $this->find($organization);

        return $this->run($organization, fn () => $action->handle($organization, $request->user()),
            "Structure « {$organization->legal_name} » réactivée. Ses membres en sont prévenus.");
    }

    public function acceptDocument(Request $request, string $organization, string $document, ReviewOrganizationDocument $action): RedirectResponse
    {
        return $this->reviewDocument($organization, $document, 'acceptée.',
            fn (OrganizationDocument $document) => $action->handle($document, $request->user(), ReviewStatus::Accepted));
    }

    public function rejectDocument(ReasonRequest $request, string $organization, string $document, ReviewOrganizationDocument $action): RedirectResponse
    {
        return $this->reviewDocument($organization, $document, 'refusée. Les titulaires et gestionnaires en sont prévenus, avec le motif.',
            fn (OrganizationDocument $document) => $action->handle($document, $request->user(), ReviewStatus::Rejected, $request->reason()));
    }

    /** @param  callable(OrganizationDocument): mixed  $review */
    private function reviewDocument(string $organization, string $document, string $result, callable $review): RedirectResponse
    {
        $organization = $this->find($organization);
        $document = $organization->documents()->withTrashed()->where('uuid', $document)->firstOrFail();

        if ($document->trashed()) {
            return redirect()->route('admin.organizations.show', $organization)
                ->with('error', 'Le chargeur a retiré ou remplacé cette pièce entre-temps. Contrôlez les pièces affichées.');
        }

        return $this->run($organization, fn () => $review($document), "Pièce « {$document->kind->label()} » {$result}");
    }

    /** Un refus du domaine (décision déjà prise, informations modifiées…) ramène à la fiche, relue, avec son message. */
    private function run(Organization $organization, callable $action, string $success): RedirectResponse
    {
        $response = redirect()->route('admin.organizations.show', $organization);

        try {
            $action();
        } catch (PortailException $e) {
            return $response->with('error', $e->getMessage());
        }

        Cache::forget(QueueCounts::CACHE_KEY);

        return $response->with('success', $success);
    }

    private function find(string $uuid): Organization
    {
        return OrganizationQueue::query()->where('uuid', $uuid)->firstOrFail();
    }

    /** @param  Builder<Organization>  $query */
    private function search(Builder $query, string $term): void
    {
        $like = fn (string $value) => '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value).'%';
        $text = $like($term);

        $query->where(fn (Builder $query) => $query
            ->whereRaw("organizations.legal_name like ? escape '!'", [$text])
            ->orWhereRaw("organizations.ncc like ? escape '!'", [$like(Organization::normalizeNcc($term))])
            ->orWhereRaw("organizations.rccm like ? escape '!'", [$text])
            ->orWhereHas('members', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereRaw("users.name like ? escape '!'", [$text])
                ->orWhereRaw("users.email like ? escape '!'", [$text]))));
    }

    /**
     * Dossiers de la structure, hors brouillons : un brouillon n'a pas été transmis à l'OIC.
     *
     * @return array<string, int> module => nombre
     */
    private function files(Organization $organization): array
    {
        return [
            'BSC' => $organization->bscRequests()->whereNot('status', BscStatus::Draft)->count(),
            'DUT' => $organization->dutDocuments()->whereNot('status', DutStatus::Draft)->count(),
            'Offres de fret' => $organization->freightOffers()->whereNot('status', FreightOfferStatus::Draft)->count(),
            'Convois' => $organization->convoys()->count(),
            'Services de terrain' => $organization->fieldRequests()->whereNot('status', FieldRequestStatus::Draft)->count(),
            'Cartes du chargeur' => $organization->shipperCards()->count(),
            'Inscriptions aux séminaires' => $organization->seminarRegistrations()->count(),
            'Tickets d’assistance' => $organization->tickets()->count(),
        ];
    }

    private function attachment(Organization $organization, OrganizationDocument $document, ?OrganizationReopening $reopening): Attachment
    {
        $route = ['organization' => $organization->uuid, 'document' => $document->uuid];
        $note = $document->reviewed_at === null ? null
            : 'Contrôlée le '.DisplayDate::format($document->reviewed_at, 'DD/MM/YYYY HH:mm').' par '.($document->reviewer?->name ?? 'un compte supprimé')
                .($reopening?->predates($document) ? ', avant la modification des informations : à relire.' : '.');

        return Attachment::fromModel($document, [
            RecordAction::transition("accept-{$document->uuid}", 'Accepter', route('admin.organizations.documents.accept', $route), $document, 'review', ReviewStatus::Accepted, 'success'),
            RecordAction::transition("reject-{$document->uuid}", 'Refuser', route('admin.organizations.documents.reject', $route), $document, 'review', ReviewStatus::Rejected, 'error', reason: true,
                confirm: "Pièce « {$document->kind->label()} » ({$document->original_name}). ".($organization->isVerified()
                    ? 'La structure reste vérifiée.'
                    : 'La structure ne pourra pas être vérifiée tant que le chargeur n’a pas remplacé ou retiré cette pièce.'),
                reasonHelp: 'Ce texte est envoyé par e-mail et dans le portail aux titulaires et gestionnaires de la structure. N’y mettez aucune note interne.'),
        ], $note);
    }

    /** @return list<RecordAction> */
    private function actions(Organization $organization, bool $blocked, ?OrganizationReopening $reopening): array
    {
        $hint = 'communiqué aux membres';
        $help = 'Ce texte est envoyé par e-mail et dans le portail à tous les membres actifs de la structure. N’y mettez aucune note interne.';
        $warning = match (true) {
            $organization->documents->isEmpty() => 'Aucune pièce n’est jointe : rien ne prouve ici les informations déclarées. Ne confirmez que si vous les avez contrôlées autrement.',
            $reopening !== null && $organization->documents->contains(fn (OrganizationDocument $document) => $reopening->predates($document)) => 'Des pièces ont été contrôlées avant la modification des informations. Relisez-les avant de confirmer.',
            default => null,
        };

        return [
            ...$blocked ? [] : [RecordAction::transition('verify', 'Vérifier la structure', route('admin.organizations.verify', $organization), $organization, 'review', VerificationStatus::Verified, 'success',
                confirm: "« {$organization->legal_name} », NCC {$organization->ncc}, RCCM ".($organization->rccm ?? 'non renseigné').'. La structure pourra soumettre ses démarches en ligne. Ses membres en sont prévenus.',
                from: [VerificationStatus::Pending], warning: $warning, fields: ['fingerprint' => $organization->controlledFingerprint()])],
            RecordAction::transition('reject', 'Refuser la structure', route('admin.organizations.reject', $organization), $organization, 'review', VerificationStatus::Rejected, 'error', reason: true,
                confirm: 'Le chargeur pourra corriger ses informations et renvoyer sa demande. Dites-lui ce qu’il doit corriger.', reasonHint: $hint, reasonHelp: $help),
            RecordAction::transition('suspend', 'Suspendre la structure', route('admin.organizations.suspend', $organization), $organization, 'review', VerificationStatus::Suspended, 'error', reason: true,
                confirm: 'Les démarches en ligne de la structure sont suspendues ; ses dossiers restent consultables. Vous pourrez la réactiver.', reasonHint: $hint, reasonHelp: $help),
            RecordAction::transition('reactivate', 'Réactiver la structure', route('admin.organizations.reactivate', $organization), $organization, 'review', VerificationStatus::Verified,
                confirm: 'La structure redevient « Vérifiée » et peut de nouveau soumettre ses démarches en ligne. Ses membres en sont prévenus.', from: [VerificationStatus::Suspended]),
        ];
    }
}
