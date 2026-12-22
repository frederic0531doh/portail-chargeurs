<?php

namespace App\Http\Controllers\Portail\Support;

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
     * Chaque dossier s'ouvre sur sa fiche.
     *
     * @return Row
     */
    private function row(Model $file): array
    {
        [$code, $url] = match (true) {
            $file instanceof BscRequest => ['BSC', route('app.bsc.show', $file)],
            $file instanceof DutDocument => ['DUT', route('app.dut.show', $file)],
            $file instanceof FieldRequest => [$file->type->referencePrefix(), route('app.field.show', $file)],
            $file instanceof FreightOffer => ['FRET', route('app.freight.offers.show', $file)],
            $file instanceof Convoy => ['GEO', route('app.convoys.show', $file)],
        };

        return [
            'reference' => $file->reference,
            'code' => $code,
            'subject' => Files::subject($file),
            'date' => DisplayDate::format($file->created_at),
            'status' => $file->currentStatus(),
            'url' => $url,
            'hint' => __('portail.dashboard.open_file'),
        ];
    }
}
