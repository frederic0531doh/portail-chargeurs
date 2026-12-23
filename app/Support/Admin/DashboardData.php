<?php

namespace App\Support\Admin;

use App\Actions\Bsc\AssignBscRequest;
use App\Enums\FieldRequestStatus;
use App\Enums\FieldRequestType;
use App\Enums\FreightOfferStatus;
use App\Enums\TicketStatus;
use App\Models\ConvoyEvent;
use App\Models\FieldRequest;
use App\Models\FreightOffer;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Staff\AssignedFiles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Chiffres réels du tableau de bord, limités aux modules permis à l'agent. */
class DashboardData
{
    public function __construct(private QueueCounts $queues) {}

    /** @return list<array{label: string, value: int, hint: string, icon: string, url: ?string}> */
    public function stats(User $user): array
    {
        $stats = [];

        foreach ([
            [AdminModule::Organizations, 'Comptes à vérifier', 'structures en attente de vérification'],
            [AdminModule::Cards, 'Cartes à traiter', 'demandes et renouvellements de carte'],
            [AdminModule::Bsc, 'BSC à instruire', 'soumis ou en traitement'],
            [AdminModule::Seminars, 'Inscriptions à confirmer', 'séminaires de formation'],
            [AdminModule::Tickets, 'Tickets ouverts', 'reçus ou en cours'],
        ] as [$module, $label, $hint]) {
            if ($module->allows($user)) {
                $stats[] = ['label' => $label, 'value' => (int) $this->queues->for($module), 'hint' => $hint, 'icon' => $module->icon(), 'url' => $module === AdminModule::Seminars && $module->url()
                    ? route('admin.seminars.index', ['statut' => SeminarQueue::ToConfirm->value]) : $module->url()];
            }
        }

        if (AdminModule::Parking->allows($user)) {
            $stats[] = ['label' => 'Terrain du jour', 'value' => $this->fieldRequestsToday(), 'hint' => 'demandes prévues aujourd’hui', 'icon' => 'truck', 'url' => null];
        }

        if (AdminModule::Freight->allows($user)) {
            $stats[] = ['label' => 'Offres de fret ouvertes', 'value' => FreightOffer::query()->marketplace()->count(), 'hint' => 'sur la place de marché', 'icon' => AdminModule::Freight->icon(), 'url' => route('admin.freight.index', ['statut' => FreightOfferStatus::Open->value])];
        }

        if (AdminModule::Convoys->allows($user)) {
            $stats[] = ['label' => 'Alertes convois', 'value' => (int) $this->queues->for(AdminModule::Convoys), 'hint' => 'à acquitter', 'icon' => 'alert', 'url' => route('admin.convoys.alerts.index')];
        }

        return $stats;
    }

    /**
     * Dossiers en cours assignés à l'agent, les plus anciens d'abord.
     *
     * @return Collection<int, Model>
     */
    public function assigned(User $user, int $limit = 10): Collection
    {
        $records = collect();

        if (AdminModule::Bsc->allows($user)) {
            $records = $records->concat(BscQueue::withSentAt(BscQueue::received())->with('organization')->where('assigned_to', $user->getKey())
                ->whereIn('status', AssignBscRequest::OPEN)
                ->orderBy('sent_at')->limit($limit)->get());
        }

        if (AdminModule::Parking->allows($user)) {
            $records = $records->concat(FieldRequest::query()->with('organization')->where('assigned_to', $user->getKey())
                ->whereIn('status', [FieldRequestStatus::Submitted, FieldRequestStatus::InReview, FieldRequestStatus::Confirmed])
                ->oldest()->limit($limit)->get());
        }

        if (AdminModule::Tickets->allows($user)) {
            $records = $records->concat(Ticket::query()->with('organization')->where('assigned_to', $user->getKey())
                ->whereIn('status', [TicketStatus::Received, TicketStatus::InProgress])
                ->oldest()->limit($limit)->get());
        }

        return $records->sortBy(fn (Model $record) => $record->sent_at ?? $record->created_at)->take($limit)->values();
    }

    /** Tous les dossiers en cours assignés à l'agent, dans les modules qui lui sont permis. */
    public function assignedCount(User $user): int
    {
        $files = AssignedFiles::count($user);

        return (AdminModule::Bsc->allows($user) ? $files['bsc'] : 0)
            + (AdminModule::Parking->allows($user) ? $files['field'] : 0)
            + (AdminModule::Tickets->allows($user) ? $files['tickets'] : 0);
    }

    /**
     * Demandes créées depuis 30 jours, hors brouillons.
     *
     * @return list<array{label: string, value: int}>
     */
    public function requestsByService(User $user): array
    {
        $since = now()->subDays(30);
        $rows = [];

        foreach ([
            [AdminModule::Bsc, BscQueue::received()],
            [AdminModule::Dut, DutRegister::issued()],
            [AdminModule::Freight, FreightOffer::query()->whereNot('status', FreightOfferStatus::Draft)],
        ] as [$module, $query]) {
            if ($module->allows($user)) {
                $rows[] = ['label' => $module->label(), 'value' => $query->where('created_at', '>=', $since)->count()];
            }
        }

        if (AdminModule::Parking->allows($user)) {
            $totals = FieldRequest::query()->where('created_at', '>=', $since)->where('status', '!=', FieldRequestStatus::Draft)
                ->toBase()->groupBy('type')->selectRaw('type, count(*) as total')->pluck('total', 'type');

            foreach (FieldRequestType::cases() as $type) {
                $rows[] = ['label' => $type->label(), 'value' => (int) ($totals[$type->value] ?? 0)];
            }
        }

        return $rows;
    }

    /**
     * Alertes à acquitter les plus récentes, ou null si l'agent ne suit pas les convois.
     *
     * @return EloquentCollection<int, ConvoyEvent>|null
     */
    public function recentAlerts(User $user): ?EloquentCollection
    {
        return AdminModule::Convoys->allows($user)
            ? $this->alerts()->with('convoy')->latest('occurred_at')->limit(5)->get()
            : null;
    }

    /**
     * Arrêts prolongés et sorties de corridor non acquittés, comme la file « Alertes ».
     *
     * @return Builder<ConvoyEvent>
     */
    private function alerts(): Builder
    {
        return ConvoyAlertState::Pending->query();
    }

    private function fieldRequestsToday(): int
    {
        $today = now(config('portail.timezone'));

        return FieldRequest::query()
            ->whereIn('status', [FieldRequestStatus::Submitted, FieldRequestStatus::InReview, FieldRequestStatus::Confirmed])
            ->whereBetween('requested_for', [$today->copy()->startOfDay()->utc(), $today->copy()->endOfDay()->utc()])
            ->count();
    }
}
