<?php

namespace App\Enums\Concerns;

use Illuminate\Support\Str;

/** Libellé traduit : lang/{fr,en}/enums.php, clé = nom de l'enum en snake_case. */
trait HasLabel
{
    public function label(): string
    {
        return __('enums.'.Str::snake(class_basename(self::class)).'.'.$this->value);
    }

    /** @return array<string, string> valeur => libellé, pour les listes de choix */
    public static function options(): array
    {
        return array_combine(
            array_column(self::cases(), 'value'),
            array_map(fn (self $case) => $case->label(), self::cases()),
        );
    }
}
