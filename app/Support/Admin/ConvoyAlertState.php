<?php

namespace App\Support\Admin;

use App\Models\ConvoyEvent;
use Illuminate\Database\Eloquent\Builder;

/** Onglets de la file « Alertes » des convois (`?etat=`). */
enum ConvoyAlertState: string
{
    case Pending = 'pending';
    case Acknowledged = 'acknowledged';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'À traiter',
            self::Acknowledged => 'Acquittées',
        };
    }

    /**
     * Alertes d'un convoi existant, dans cet état.
     *
     * @return Builder<ConvoyEvent>
     */
    public function query(): Builder
    {
        $alerts = ConvoyEvent::query()->whereHas('convoy');

        return match ($this) {
            self::Pending => $alerts->pendingAlerts(),
            self::Acknowledged => $alerts->whereIn('type', ConvoyEvent::ALERTS)->whereNotNull('acknowledged_at'),
        };
    }
}
