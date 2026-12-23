<?php

namespace App\Support;

use App\Models\BscRequest;
use App\Models\Contracts\Payable;
use App\Models\FieldRequest;
use App\Models\SeminarRegistration;
use App\Models\ShipperCard;
use Illuminate\Database\Eloquent\Model;

/** Types payables admis par `POST /payments` (`payable_type`). Chaque module payable ajoute le sien. */
final class PayableTypes
{
    public const MODELS = [
        'bsc' => BscRequest::class,
        'field_request' => FieldRequest::class,
        'shipper_card' => ShipperCard::class,
        'seminar_registration' => SeminarRegistration::class,
    ];

    /** Dossier du chargeur ou 404 ; la policy est vérifiée par StartPayment. */
    public static function find(string $type, string $uuid): Model&Payable
    {
        return self::MODELS[$type]::query()->where('uuid', $uuid)->firstOrFail();
    }

    public static function nameOf(string $morphType): string
    {
        foreach (self::MODELS as $name => $model) {
            if ((new $model)->getMorphClass() === $morphType) {
                return $name;
            }
        }

        return $morphType;
    }
}
