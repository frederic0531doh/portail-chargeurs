<?php

namespace App\Http\Controllers\Portail\Support;

use App\Enums\FieldRequestType;
use App\Http\Controllers\Portail\App\FieldController;
use App\Models\Convoy;
use App\Models\FieldRequest;
use App\Models\FreightOffer;
use App\Models\Organization;
use App\Support\DisplayDate;
use App\Support\Shipper\Files;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Dossiers du domaine (App\Support\Shipper\Files), présentés dans le tableau de bord web.
 *
 * @phpstan-type Row array{reference: string, code: string, subject: string, date: ?string, status: object, url: string, service: string}
 */
class ShipperFiles
{
    public const SEARCH_LIMIT = Files::SEARCH_LIMIT;

    private Files $files;

    public function __construct(Organization $organization)
    {
        $this->files = new Files($organization);
    }

    /** @return Collection<int, Row> */
    public function recent(): Collection
    {
        return $this->files->recent()->map($this->row(...));
    }

    /** @return Collection<int, Row> un résultat de plus que la limite, si la liste est incomplète */
    public function search(string $term): Collection
    {
        return $this->files->search($term)->map($this->row(...));
    }

    /**
     * Les écrans de détail ne lisent pas encore les vrais dossiers : le lien mène à la liste du service.
     *
     * @return Row
     */
    private function row(Model $file): array
    {
        [$code, $service, $url] = match (true) {
            $file instanceof FieldRequest => $this->field($file->type),
            $file instanceof FreightOffer => ['FRET', 'fret', route('app.freight.index', ['onglet' => 'publications'])],
            $file instanceof Convoy => ['GEO', 'geo', route('app.convoys.index')],
            default => [strtoupper($type = Files::type($file)), $type, route("app.{$type}.index")], // BSC et DUT
        };

        return [
            'reference' => $file->reference,
            'code' => $code,
            'subject' => Files::subject($file),
            'date' => DisplayDate::format($file->created_at),
            'status' => $file->currentStatus(),
            'url' => $url,
            'service' => __('portail.services.'.$service),
        ];
    }

    /** @return array{string, string, string} */
    private function field(FieldRequestType $type): array
    {
        $key = ShipperCounters::menuKey($type);

        return [$type->referencePrefix(), $key, route('app.field.index', array_search($key, FieldController::TYPES, true))];
    }
}
