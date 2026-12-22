<?php

namespace App\Http\Controllers\Portail\Support;

use App\Enums\UserType;
use App\Models\BscRequest;
use App\Models\DutDocument;
use App\Models\FieldRequest;
use App\Models\StatusHistory;
use Illuminate\Support\Collection;

/** Historique d'un dossier, pour le chargeur. Seule l'origine est donnée, jamais le nom d'un agent. */
final class FileHistory
{
    /**
     * Du plus récent au plus ancien, création comprise.
     *
     * @param  string  $created  libellé de la création
     * @return Collection<int, array{label: string, by: string, date: string, comment: ?string}>
     */
    public static function of(BscRequest|DutDocument|FieldRequest $file, string $created): Collection
    {
        return $file->statusHistories->toBase()->map(fn (StatusHistory $history) => [
            'label' => $file->status::from($history->to)->label(),
            'by' => __('portail.bsc.history.'.match ($history->user?->type) {
                UserType::Staff => 'oic',
                UserType::Shipper => 'shipper',
                null => 'system',
            }),
            'date' => BscScreen::moment($history->created_at),
            'comment' => $history->comment,
        ])->push([
            'label' => $created,
            'by' => __('portail.bsc.history.shipper'),
            'date' => BscScreen::moment($file->created_at),
            'comment' => null,
        ]);
    }
}
