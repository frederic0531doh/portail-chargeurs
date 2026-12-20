<?php

namespace App\Support\Convoy;

use App\Support\Dut\DutFields;
use Carbon\CarbonImmutable;
use Closure;

/** Formats communs du module Convois : dates saisies, immatriculations. Commun au web, à l'API et aux actions. */
final class ConvoyFields
{
    public const PLATE = ['string', 'max:20', 'regex:/^[A-Z0-9]+(?:[ -]+[A-Z0-9]+)*$/'];

    /** Date, avec ou sans heure, avec ou sans fuseau (heure d'Abidjan sans fuseau), comme le départ d'un DUT. */
    public static function dateRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (! is_string($value) || ! preg_match(DutFields::DEPARTURE, $value, $date) || ! checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
                $fail('validation.date')->translate();
            }
        };
    }

    public static function parseDate(?string $value): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse($value, config('portail.timezone'))->utc();
    }
}
