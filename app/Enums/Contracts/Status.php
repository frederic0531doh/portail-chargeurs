<?php

namespace App\Enums\Contracts;

/** Statut d'un cycle de vie (docs/portail/workflows.md). */
interface Status extends \BackedEnum
{
    public function label(): string;

    /** Pastille du portail : `ok`, `wait`, `info` ou `draft`, rien d'autre. */
    public function color(): string;

    /** @return list<static> */
    public function transitions(): array;

    public function canTransitionTo(self $to): bool;
}
