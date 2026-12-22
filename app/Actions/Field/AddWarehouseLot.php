<?php

namespace App\Actions\Field;

use App\Actions\Field\Concerns\ChecksConfirmedRequest;
use App\Actions\Field\Concerns\LocksField;
use App\Enums\FieldRequestType;
use App\Models\FieldRequest;
use App\Models\User;
use App\Models\WarehouseLot;
use App\Support\Dut\DutFields;
use App\Support\Field\FieldRequestFields;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Lot entré en entrepôt réel sous douane, pour une demande confirmée. */
class AddWarehouseLot
{
    use ChecksConfirmedRequest, LocksField;

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'description' => ['required', 'string', 'max:255'],
            'weight_t' => ['nullable', ...FieldRequestFields::measureRules()],
            'volume_m3' => ['nullable', ...FieldRequestFields::measureRules()],
            'entered_at' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail) {
                if (! is_string($value) || ! preg_match(DutFields::DEPARTURE, $value, $date) || ! checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
                    $fail('validation.date')->translate();
                }
            }],
        ];
    }

    /** @param  array{description?: string, weight_t?: float|string|null, volume_m3?: float|string|null, entered_at?: string|null}  $data */
    public function handle(FieldRequest $request, User $agent, array $data): WarehouseLot
    {
        $data = Validator::make($data, self::rules())->validate();

        return DB::transaction(function () use ($request, $agent, $data) {
            $this->lockAs($agent, 'manageLots', $request);
            $this->ensureConfirmed($request, FieldRequestType::BondedWarehouse);

            $lot = $request->warehouseLots()->create([
                ...$data,
                'entered_at' => isset($data['entered_at']) ? CarbonImmutable::parse($data['entered_at'], config('portail.timezone'))->utc() : now(),
            ]);
            $lot->logActivity('warehouse_lot.created', ['field_request' => $request->reference], $agent);

            return $lot;
        });
    }
}
