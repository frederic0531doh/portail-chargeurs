<?php

namespace App\Actions\Field;

use App\Actions\Field\Concerns\ChecksConfirmedRequest;
use App\Actions\Field\Concerns\LocksField;
use App\Enums\FieldRequestType;
use App\Exceptions\ActionRefused;
use App\Models\User;
use App\Models\WarehouseLot;
use App\Support\Field\FieldRequestFields;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Sortie fractionnée d'un lot (dédouanement par lots), ajoutée à `release_batches`. Le poids et le volume sortis ne
 * dépassent pas ceux du lot, s'ils sont connus. Le lot est sorti à la dernière sortie (`final`) ou quand tout son poids
 * ou tout son volume est sorti.
 */
class ReleaseWarehouseLot
{
    use ChecksConfirmedRequest, LocksField;

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'weight_t' => ['nullable', ...FieldRequestFields::measureRules()],
            'volume_m3' => ['nullable', ...FieldRequestFields::measureRules()],
            'reference' => ['nullable', 'string', 'max:50'], // n° de la déclaration de sortie
            'final' => ['sometimes', 'boolean'],
        ];
    }

    /** @param  array{weight_t?: float|string|null, volume_m3?: float|string|null, reference?: string|null, final?: bool}  $data */
    public function handle(WarehouseLot $lot, User $agent, array $data): WarehouseLot
    {
        $data = Validator::make($data, self::rules())->validate();

        return DB::transaction(function () use ($lot, $agent, $data) {
            $request = $lot->fieldRequest()->firstOrFail();
            $this->lock($request);
            Gate::forUser($agent->fresh())->authorize('manageLots', $request);
            $this->ensureConfirmed($request, FieldRequestType::BondedWarehouse);
            $this->lock($lot);

            if ($lot->isReleased()) {
                throw ActionRefused::because('warehouse_lot.released');
            }

            $reached = false;

            foreach (['weight_t', 'volume_m3'] as $measure) {
                $total = round($lot->releasedTotal($measure) + (float) ($data[$measure] ?? 0), 2);

                if ($lot->{$measure} !== null && $total > (float) $lot->{$measure}) {
                    throw ValidationException::withMessages([$measure => __('domain.warehouse_lot_exceeded')]);
                }

                $reached = $reached || ($lot->{$measure} !== null && isset($data[$measure]) && $total === round((float) $lot->{$measure}, 2));
            }

            $final = (bool) ($data['final'] ?? false) || $reached;
            $batches = $lot->release_batches ?? [];
            $batches[] = [
                'released_at' => now()->toIso8601String(),
                'weight_t' => isset($data['weight_t']) ? (float) $data['weight_t'] : null,
                'volume_m3' => isset($data['volume_m3']) ? (float) $data['volume_m3'] : null,
                'reference' => $data['reference'] ?? null,
            ];

            $lot->forceFill(['release_batches' => $batches, 'released_at' => $final ? now() : null])->save();
            $lot->logActivity('warehouse_lot.batch_released', ['batch' => count($batches), 'final' => $final], $agent);

            return $lot;
        });
    }
}
