<?php

namespace App\Support\Payment;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Support\PayableTypes;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * Liste des paiements de l'administration (`finance`, `super_admin`) et de l'export comptable : statut, type de dossier,
 * période de création (dates d'Abidjan, bornes comprises), structure, prestataire, identifiant ou référence du prestataire.
 */
final class PaymentSearch
{
    /**
     * @param  bool  $periodRequired  export comptable : période obligatoire (durée contrôlée par ExportPayments)
     * @return array<string, array<int, mixed>>
     */
    public static function rules(bool $periodRequired = false): array
    {
        $presence = $periodRequired ? 'required' : 'nullable';

        return [
            'status' => ['nullable', Rule::enum(PaymentStatus::class)],
            'type' => ['nullable', Rule::in(array_keys(PayableTypes::MODELS))],
            'from' => [$presence, 'date_format:Y-m-d'],
            'to' => [$presence, 'date_format:Y-m-d', 'after_or_equal:from'],
            'organization' => ['nullable', 'uuid'],
            'provider' => ['nullable', 'string', 'max:50'],
            'q' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @param  array{status?: string|null, type?: string|null, from?: string|null, to?: string|null, organization?: string|null, provider?: string|null, q?: string|null}  $filters  valeurs validées par rules()
     * @return Builder<Payment>
     */
    public static function query(array $filters): Builder
    {
        $timezone = config('portail.timezone');
        $query = Payment::query()->with(['organization:id,uuid,legal_name,ncc', 'payable']);

        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }

        if (filled($filters['type'] ?? null)) {
            $query->where('payable_type', (new (PayableTypes::MODELS[$filters['type']]))->getMorphClass());
        }

        if (filled($filters['from'] ?? null)) {
            $query->where('created_at', '>=', CarbonImmutable::parse($filters['from'], $timezone)->startOfDay()->utc());
        }

        if (filled($filters['to'] ?? null)) {
            $query->where('created_at', '<', CarbonImmutable::parse($filters['to'], $timezone)->addDay()->startOfDay()->utc());
        }

        if (filled($filters['organization'] ?? null)) {
            $query->whereHas('organization', fn (Builder $organizations) => $organizations->where('uuid', $filters['organization']));
        }

        if (filled($filters['provider'] ?? null)) {
            $query->where('provider', $filters['provider']);
        }

        if (filled($q = trim((string) ($filters['q'] ?? '')))) {
            $query->where(fn (Builder $search) => $search->where('provider_reference', $q)->orWhere('refund_reference', $q)
                ->when(str($q)->isUuid(), fn (Builder $byUuid) => $byUuid->orWhere('uuid', strtolower($q))));
        }

        return $query->latest('id');
    }
}
