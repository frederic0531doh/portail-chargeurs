<?php

namespace App\Http\Controllers\Portail\Support;

use App\Enums\FieldRequestType;
use App\Http\Controllers\Portail\App\FieldController;
use App\Models\BscRequest;
use App\Models\Convoy;
use App\Models\DutDocument;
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
 * @phpstan-type Row array{reference: string, code: string, subject: string, date: ?string, status: object, url: string, hint: string}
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
     * Un BSC, un DUT, un convoi ou une offre de fret s'ouvre sur son dossier. Les autres écrans de détail ne lisent pas encore les vrais dossiers :
     * le lien mène à la liste du service.
     *
     * @return Row
     */
    private function row(Model $file): array
    {
        [$code, $service, $url] = match (true) {
            $file instanceof BscRequest => ['BSC', 'bsc', route('app.bsc.show', $file)],
            $file instanceof DutDocument => ['DUT', 'dut', route('app.dut.show', $file)],
            $file instanceof FieldRequest => $this->field($file->type),
            $file instanceof FreightOffer => ['FRET', 'fret', route('app.freight.offers.show', $file)],
            $file instanceof Convoy => ['GEO', 'geo', route('app.convoys.show', $file)],
        };

        return [
            'reference' => $file->reference,
            'code' => $code,
            'subject' => Files::subject($file),
            'date' => DisplayDate::format($file->created_at),
            'status' => $file->currentStatus(),
            'url' => $url,
            'hint' => $file instanceof BscRequest || $file instanceof DutDocument || $file instanceof Convoy || $file instanceof FreightOffer
                ? __('portail.dashboard.open_file')
                : __('portail.dashboard.open_list', ['service' => __('portail.services.'.$service)]),
        ];
    }

    /** @return array{string, string, string} */
    private function field(FieldRequestType $type): array
    {
        $key = ShipperCounters::menuKey($type);

        return [$type->referencePrefix(), $key, route('app.field.index', array_search($key, FieldController::TYPES, true))];
    }
}
