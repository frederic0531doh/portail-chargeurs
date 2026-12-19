<?php

namespace App\Support\Admin;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** État de la double authentification d'un agent, affiché par <x-admin.status-badge>. */
enum TwoFactorState: string
{
    case Active = 'active';
    case Pending = 'pending';
    case None = 'none';

    public static function of(User $user): self
    {
        return match (true) {
            $user->two_factor_secret === null => self::None,
            $user->two_factor_confirmed_at === null => self::Pending,
            default => self::Active,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Pending => 'À confirmer',
            self::None => 'Non activée',
        };
    }

    public function color(): string
    {
        return $this === self::Active ? 'ok' : 'wait';
    }

    /** @return array<string, string> valeur => libellé */
    public static function options(): array
    {
        return array_combine(array_column(self::cases(), 'value'), array_map(fn (self $state) => $state->label(), self::cases()));
    }

    /** @param  Builder<User>  $query */
    public function filter(Builder $query): void
    {
        match ($this) {
            self::Active => $query->whereNotNull('two_factor_secret')->whereNotNull('two_factor_confirmed_at'),
            self::Pending => $query->whereNotNull('two_factor_secret')->whereNull('two_factor_confirmed_at'),
            self::None => $query->whereNull('two_factor_secret'),
        };
    }
}
