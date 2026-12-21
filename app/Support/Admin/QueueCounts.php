<?php

namespace App\Support\Admin;

use App\Enums\FieldRequestStatus;
use App\Enums\FieldRequestType;
use App\Enums\SeminarRegistrationStatus;
use App\Enums\ShipperCardStatus;
use App\Enums\TicketStatus;
use App\Enums\VerificationStatus;
use App\Models\BscRequest;
use App\Models\FieldRequest;
use App\Models\Organization;
use App\Models\SeminarRegistration;
use App\Models\ShipperCard;
use App\Models\Ticket;
use Illuminate\Support\Facades\Cache;

/**
 * Dossiers qui attendent une décision de l'OIC, par module (badges du menu, tableau de bord).
 * Les compteurs sont communs à tous les agents ; l'affichage est limité par la permission du module.
 */
class QueueCounts
{
    public const CACHE_KEY = 'admin.queues';

    public const CACHE_SECONDS = 60;

    /** @return array<string, int> module => nombre de dossiers ; un module sans file n'y figure pas */
    public function all(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, fn () => $this->count());
    }

    /** null : ce module n'a pas de file d'attente. */
    public function for(AdminModule $module): ?int
    {
        return $this->all()[$module->value] ?? null;
    }

    /** @return array<string, int> */
    private function count(): array
    {
        $field = FieldRequest::query()
            ->whereIn('status', [FieldRequestStatus::Submitted, FieldRequestStatus::InReview])
            ->toBase()->groupBy('type')->selectRaw('type, count(*) as total')->pluck('total', 'type');

        return [
            AdminModule::Organizations->value => Organization::query()->where('verification_status', VerificationStatus::Pending)->count(),
            AdminModule::Cards->value => ShipperCard::query()->where('status', ShipperCardStatus::Pending)->count(),
            AdminModule::Bsc->value => BscRequest::query()->whereIn('status', BscQueue::TO_INSTRUCT)->count(),
            AdminModule::Convoys->value => ConvoyAlertState::Pending->query()->count(),
            AdminModule::Parking->value => (int) ($field[FieldRequestType::Parking->value] ?? 0),
            AdminModule::Warehouse->value => (int) ($field[FieldRequestType::BondedWarehouse->value] ?? 0),
            AdminModule::Transit->value => (int) ($field[FieldRequestType::Transit->value] ?? 0),
            AdminModule::Escort->value => (int) ($field[FieldRequestType::Escort->value] ?? 0),
            AdminModule::Seminars->value => SeminarRegistration::query()->where('status', SeminarRegistrationStatus::Pending)->count(),
            AdminModule::Tickets->value => Ticket::query()->whereIn('status', [TicketStatus::Received, TicketStatus::InProgress])->count(),
        ];
    }
}
