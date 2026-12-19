<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReviewStatus;
use App\Enums\ShipperProfile;
use App\Enums\VerificationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReasonRequest;
use App\Models\Organization;
use App\Models\StatusHistory;
use App\Support\Admin\Attachment;
use App\Support\Admin\RecordAction;
use App\Support\Admin\TableSort;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** Composants d'instruction avec des exemples en mémoire : rien n'est lu ni écrit en base. Local seulement. */
class ComponentDemoController extends Controller
{
    public function show(Request $request): View
    {
        $this->localOnly();
        $records = $this->records();
        $record = $records->first();

        return view('admin.components', [
            'record' => $record,
            'records' => new LengthAwarePaginator($records, 42, 3, 1, ['path' => $request->url()]),
            'sort' => TableSort::from($request, ['legal_name', 'created_at']),
            'actions' => $this->actions($record),
            'attachments' => [
                new Attachment('RCCM', 'exemple.png', asset('images/portail/favicon-oic.png'), ReviewStatus::Pending),
                new Attachment('Compte contribuable (NCC)', 'exemple.docx', asset('images/portail/favicon-oic.png'), ReviewStatus::Rejected, 'Exemple de commentaire.'),
            ],
        ]);
    }

    /** Simule une action avec motif. */
    public function store(ReasonRequest $request): RedirectResponse
    {
        $this->localOnly();

        return back()->with('success', 'Démonstration : aucun dossier n’a été modifié.');
    }

    private function localOnly(): void
    {
        abort_unless(app()->isLocal(), 404);
    }

    /** @return list<RecordAction> */
    private function actions(Organization $record): array
    {
        $url = route('admin.components.store');

        return [
            RecordAction::transition('verify', 'Valider', $url, $record, 'review', VerificationStatus::Verified, 'success', reason: true, confirm: 'Exemple d’action : un motif est demandé.', from: [VerificationStatus::Pending]),
            RecordAction::transition('reject', 'Refuser', $url, $record, 'review', VerificationStatus::Rejected, 'error', reason: true),
            RecordAction::transition('suspend', 'Suspendre', $url, $record, 'review', VerificationStatus::Suspended, 'warning', reason: true),
            RecordAction::transition('reactivate', 'Réactiver', $url, $record, 'review', VerificationStatus::Verified, from: [VerificationStatus::Suspended]),
        ];
    }

    /** @return Collection<int, Organization> structures non enregistrées */
    private function records(): Collection
    {
        return collect(VerificationStatus::cases())->take(3)->map(function (VerificationStatus $status, int $index) {
            $record = new Organization(['legal_name' => 'Structure d’exemple '.($index + 1), 'profile' => ShipperProfile::Importer, 'ncc' => 'EXEMPLE-'.($index + 1)]);
            $record->forceFill([
                'uuid' => sprintf('00000000-0000-4000-8000-%012d', $index + 1),
                'verification_status' => $status,
                'created_at' => now()->subDays(5 - 2 * $index),
            ]);

            $history = new StatusHistory(['from' => 'rejected', 'to' => 'pending', 'comment' => 'Exemple de commentaire.']);
            $history->forceFill(['created_at' => now()->subDay()])->setRelation('user', null);

            return $record->setRelation('statusHistories', $record->newCollection([$history]));
        });
    }
}
