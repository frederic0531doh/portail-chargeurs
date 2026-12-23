<?php

namespace App\Actions\Payment;

use App\Models\ActivityLog;
use App\Models\Payment;
use App\Models\User;
use App\Support\Payment\AccountingExport;
use App\Support\Payment\PaymentSearch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export comptable CSV des paiements d'une période (366 jours au plus), avec les filtres de la liste. Le journal compte
 * les lignes, sans leur contenu.
 */
class ExportPayments
{
    public const MAX_DAYS = 366;

    /** @param  array<string, mixed>  $filters  `from` et `to` (AAAA-MM-JJ, dates d'Abidjan) obligatoires */
    public function handle(User $by, array $filters): StreamedResponse
    {
        Gate::forUser($by)->authorize('export', Payment::class);

        $validator = Validator::make(Arr::only($filters, array_keys(PaymentSearch::rules(true))), PaymentSearch::rules(true));
        $validator->after(function ($validator) use ($filters) {
            if (! $validator->errors()->hasAny(['from', 'to'])
                && CarbonImmutable::parse($filters['from'])->diffInDays(CarbonImmutable::parse($filters['to'])) >= self::MAX_DAYS) {
                $validator->errors()->add('to', __('domain.payment_export_period', ['days' => self::MAX_DAYS]));
            }
        });
        $validated = $validator->validate();

        $export = new AccountingExport($validated);
        ActivityLog::record('payments.exported', null, ['rows' => $export->count(), 'from' => $validated['from'], 'to' => $validated['to']], $by);

        return $export->download();
    }
}
