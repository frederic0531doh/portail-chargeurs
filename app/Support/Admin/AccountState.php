<?php

namespace App\Support\Admin;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** État du compte d'un agent, affiché par <x-admin.status-badge>. Un compte désactivé l'est d'abord, activé ou non. */
enum AccountState: string
{
    case Active = 'actif';
    case Awaiting = 'attente';
    case Disabled = 'inactif';

    public static function of(User $agent): self
    {
        return match (true) {
            ! $agent->is_active => self::Disabled,
            $agent->isAwaitingActivation() => self::Awaiting,
            default => self::Active,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Actif',
            self::Awaiting => 'En attente d’activation',
            self::Disabled => 'Désactivé',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'ok',
            self::Awaiting => 'wait',
            self::Disabled => 'neutral',
        };
    }

    /** @return array<string, string> valeur => libellé */
    public static function options(): array
    {
        return array_combine(array_column(self::cases(), 'value'), array_map(fn (self $state) => $state->label(), self::cases()));
    }

    /** @param  Builder<User>  $query  agents ; même règle que User::isAwaitingActivation() */
    public function filter(Builder $query): void
    {
        match ($this) {
            self::Active => $query->where('is_active', true)->whereNotNull('email_verified_at'),
            self::Awaiting => $query->where('is_active', true)->whereNull('email_verified_at'),
            self::Disabled => $query->where('is_active', false),
        };
    }
}
