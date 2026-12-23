<?php

namespace App\Support\Admin;

use App\Models\BscRequest;
use App\Models\Convoy;
use App\Models\DutDocument;
use App\Models\FieldRequest;
use App\Models\FreightOffer;
use App\Models\ShipperCard;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Recherche globale par référence (BSC-…, DUT-…, CV-…) ou numéro de carte du chargeur, limitée aux dossiers que l'agent
 * peut consulter. Un DUT se trouve aussi par immatriculation, transporteur ou trajet. Aucun brouillon de BSC, de DUT,
 * d’offre de fret ni de demande de terrain ; aucune carte non émise.
 */
class ReferenceSearch
{
    public const MIN_LENGTH = 3;

    public const LIMIT = 20;

    private const MODELS = [
        [AdminModule::Bsc, BscRequest::class],
        [AdminModule::Dut, DutDocument::class],
        [AdminModule::Freight, FreightOffer::class],
        [AdminModule::Convoys, Convoy::class],
        [AdminModule::Parking, FieldRequest::class], // même rôle pour les quatre services de terrain
        [AdminModule::Tickets, Ticket::class],
        [AdminModule::Cards, ShipperCard::class], // par numéro, cartes émises seulement
    ];

    /** @return Collection<int, Model> */
    public function find(User $user, string $term): Collection
    {
        $term = str_replace(['\\', '%', '_'], '', trim($term));

        if (mb_strlen($term) < self::MIN_LENGTH) {
            return collect();
        }

        return collect(self::MODELS)
            ->filter(fn (array $entry) => $entry[0]->allows($user))
            ->flatMap(fn (array $entry) => (match ($entry[1]) {
                BscRequest::class => BscQueue::received()->where('reference', 'like', "%{$term}%"),
                DutDocument::class => DutRegister::issued()->search($term),
                FreightOffer::class => FreightRegister::offers()->where('reference', 'like', "%{$term}%"),
                FieldRequest::class => FieldQueue::received()->where('reference', 'like', "%{$term}%"),
                ShipperCard::class => ShipperCard::query()->searchNumber($term),
                default => $entry[1]::query()->where('reference', 'like', "%{$term}%"),
            })
                ->with('organization')
                ->latest('id')->limit(self::LIMIT)->get())
            ->filter(fn (Model $record) => $user->can('view', $record))
            ->take(self::LIMIT)
            ->values();
    }
}
