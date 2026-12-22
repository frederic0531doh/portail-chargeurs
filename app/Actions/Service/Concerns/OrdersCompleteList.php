<?php

namespace App\Actions\Service\Concerns;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Nouvel ordre d'une liste : chaque `uuid` actuel exactement une fois, ni doublon, ni absent, ni inconnu. */
trait OrdersCompleteList
{
    /**
     * @param  list<string>  $current  `uuid` actuels
     * @return list<string> `uuid` dans le nouvel ordre, en minuscules
     *
     * @throws ValidationException
     */
    private function completeOrder(mixed $uuids, array $current): array
    {
        Validator::make(['uuids' => $uuids], [
            'uuids' => ['present', 'array', 'list'],
            'uuids.*' => ['required', 'string', 'uuid', 'distinct:ignore_case'],
        ])->validate();

        $order = array_map(strtolower(...), $uuids);
        $expected = array_map(strtolower(...), $current);
        sort($expected);
        $sorted = $order;
        sort($sorted);

        if ($sorted !== $expected) {
            throw ValidationException::withMessages(['uuids' => __('domain.service_order_incomplete')]);
        }

        return $order;
    }
}
