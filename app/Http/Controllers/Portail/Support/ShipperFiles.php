<?php

namespace App\Http\Controllers\Portail\Support;

use App\Enums\FieldRequestType;
use App\Enums\FreightProposalStatus;
use App\Enums\Packaging;
use App\Http\Controllers\Portail\App\FieldController;
use App\Models\BscRequest;
use App\Models\Convoy;
use App\Models\DutDocument;
use App\Models\FieldRequest;
use App\Models\FreightOffer;
use App\Models\Organization;
use App\Support\DisplayDate;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Dossiers d'une structure, tous services réunis : les plus récents, ou ceux qui répondent à une recherche.
 * Chaque requête part d'une relation de la structure : aucun dossier d'une autre structure n'est lu.
 *
 * @phpstan-type Row array{reference: string, code: string, subject: string, date: ?string, status: object, url: string, service: string}
 */
class ShipperFiles
{
    public const SEARCH_LIMIT = 20;

    private const RECENT = 5;

    private const MAX_WORDS = 10;

    public function __construct(private Organization $organization) {}

    /** @return Collection<int, Row> */
    public function recent(): Collection
    {
        return $this->rows([$this->bsc(), $this->dut(), $this->field(), $this->freight()], self::RECENT);
    }

    /**
     * Chaque mot doit se trouver dans la référence ou dans l'objet du dossier. Un résultat de plus que la limite
     * est lu, pour savoir si la liste est complète.
     *
     * @return Collection<int, Row>
     */
    public function search(string $term): Collection
    {
        $words = array_slice(preg_split('/[\s·→×,:]+/u', $term, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, self::MAX_WORDS);

        if ($words === []) {
            return collect();
        }

        $details = ['details->from', 'details->to', 'details->from_location', 'details->to_warehouse', 'details->goods'];
        $convoy = __('portail.dashboard.subject.convoy');

        return $this->rows([
            $this->matching($this->bsc(), $words, ['reference', 'goods_description'], [
                'port_of_loading' => __('portail.ports'), 'port_of_discharge' => __('portail.ports'), 'packaging' => Packaging::options(),
            ]),
            $this->matching($this->dut(), $words, ['reference', 'goods_description', 'origin', 'destination']),
            $this->matching($this->field(), $words, ['reference', ...$details], ['type' => FieldRequestType::options()]),
            $this->matching($this->freight(), $words, ['reference', 'goods_type', 'origin', 'destination'], static: __('portail.dashboard.subject.offer')),
            $this->matching($this->convoys(), $words, ['reference', 'origin', 'destination'], static: $convoy),
        ], self::SEARCH_LIMIT + 1);
    }

    private function bsc(): Builder
    {
        return $this->organization->bscRequests();
    }

    private function dut(): Builder
    {
        return $this->organization->dutDocuments();
    }

    private function field(): Builder
    {
        return $this->organization->fieldRequests()->with(['convoy' => $this->ownConvoy(...)]);
    }

    private function freight(): Builder
    {
        return $this->organization->freightOffers()
            ->withCount(['proposals' => fn (Builder $query) => $query->where('status', '!=', FreightProposalStatus::Withdrawn)]);
    }

    private function convoys(): Builder
    {
        return $this->organization->convoys()->withCount('vehicles');
    }

    private function ownConvoy(Builder $query): void
    {
        $query->where('convoys.organization_id', $this->organization->id);
    }

    /**
     * @param  list<string>  $words
     * @param  list<string>  $columns
     * @param  array<string, array<string, string>>  $labels  colonne => valeur en base => libellé affiché
     * @param  string  $static  mot présent dans l'objet de tous les dossiers de ce type
     */
    private function matching(Builder $query, array $words, array $columns, array $labels = [], string $static = ''): Builder
    {
        foreach ($words as $word) {
            if ($static !== '' && $this->contains($static, $word)) {
                continue;
            }

            $query->where(function (Builder $query) use ($word, $columns, $labels) {
                foreach ($columns as $column) {
                    $this->orLike($query, $column, $word);
                }

                foreach ($labels as $column => $options) {
                    $query->orWhereIn($column, array_keys(array_filter($options, fn (string $label) => $this->contains($label, $word))));
                }

                if ($query->getModel() instanceof FieldRequest) {
                    $query->orWhereHas('convoy', function (Builder $convoy) use ($word) {
                        $this->ownConvoy($convoy);

                        if (! $this->contains(__('portail.dashboard.subject.convoy'), $word)) {
                            $convoy->where(function (Builder $convoy) use ($word) {
                                foreach (['reference', 'origin', 'destination'] as $column) {
                                    $this->orLike($convoy, $column, $word);
                                }
                            });
                        }
                    });
                }
            });
        }

        return $query;
    }

    /**
     * Recherche partielle où `%` et `_` sont des caractères ordinaires. Les deux apostrophes se valent.
     * Les variantes couvrent les lettres accentuées, que lower() ignore avec SQLite.
     */
    private function orLike(Builder $query, string $column, string $word): void
    {
        $column = $query->getQuery()->getGrammar()->wrap($column);
        $lower = Str::lower($word);

        foreach (array_unique([$lower, Str::ucfirst($lower), strtolower(Str::upper($word))]) as $variant) {
            $pattern = str_replace(["'", '’'], '_', str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $variant));
            $query->orWhereRaw("lower({$column}) like ? escape '!'", ["%{$pattern}%"]);
        }
    }

    private function contains(string $text, string $word): bool
    {
        return Str::contains(str_replace('’', "'", $text), str_replace('’', "'", $word), ignoreCase: true);
    }

    /**
     * @param  list<Builder>  $queries
     * @return Collection<int, Row>
     */
    private function rows(array $queries, int $limit): Collection
    {
        return collect($queries)
            ->flatMap(fn (Builder $query) => $query->latest()->latest('id')->limit($limit)->get())
            ->sortByDesc(fn (Model $file) => $file->created_at)
            ->take($limit)->values()
            ->map($this->row(...));
    }

    /**
     * Les écrans de détail ne lisent pas encore les vrais dossiers : le lien mène à la liste du service.
     *
     * @return Row
     */
    private function row(Model $file): array
    {
        [$code, $subject, $service, $url] = match (true) {
            $file instanceof BscRequest => ['BSC', $this->bscSubject($file), 'bsc', route('app.bsc.index')],
            $file instanceof DutDocument => ['DUT', $this->join([$this->route($file->origin, $file->destination), $file->goods_description]), 'dut', route('app.dut.index')],
            $file instanceof FieldRequest => [$file->type->referencePrefix(), $this->fieldSubject($file), $key = ShipperCounters::menuKey($file->type), route('app.field.index', array_search($key, FieldController::TYPES, true))],
            $file instanceof FreightOffer => ['FRET', $this->freightSubject($file), 'fret', route('app.freight.index', ['onglet' => 'publications'])],
            $file instanceof Convoy => ['GEO', $this->join([$this->route($file->origin, $file->destination), $this->trucks($file->vehicles_count)]), 'geo', route('app.convoys.index')],
        };

        return [
            'reference' => $file->reference,
            'code' => $code,
            'subject' => $subject,
            'date' => DisplayDate::format($file->created_at),
            'status' => $file->currentStatus(),
            'url' => $url,
            'service' => __('portail.services.'.$service),
        ];
    }

    private function bscSubject(BscRequest $bsc): string
    {
        $packaging = $bsc->packaging ? $bsc->packaging->label().($bsc->containers_count ? ' × '.$bsc->containers_count : '') : null;
        $port = fn (?string $code) => $code ? (__('portail.ports')[$code] ?? $code) : null;

        return $this->join([$bsc->goods_description ?: $packaging, $this->route($port($bsc->port_of_loading), $port($bsc->port_of_discharge))]);
    }

    private function fieldSubject(FieldRequest $request): string
    {
        $details = array_filter($request->details ?? [], is_scalar(...));
        $convoy = $request->convoy;

        return $this->join([
            $request->type->label().($convoy ? ' '.__('portail.dashboard.subject.convoy').' '.$convoy->reference : ''),
            $this->route($details['from'] ?? $details['from_location'] ?? $convoy?->origin, $details['to'] ?? $details['to_warehouse'] ?? $convoy?->destination),
            $details['goods'] ?? null,
            $this->trucks((int) ($details['trucks_count'] ?? 0)),
        ]);
    }

    private function freightSubject(FreightOffer $offer): string
    {
        $goods = implode(', ', array_filter([$offer->goods_type, $this->tonnes($offer->weight_t)]));

        return $this->join([
            $goods === '' ? __('portail.dashboard.subject.offer') : __('portail.dashboard.subject.offer_of', ['goods' => $goods]),
            $this->route($offer->origin, $offer->destination),
            $offer->proposals_count ? trans_choice('portail.dashboard.subject.proposals', $offer->proposals_count) : null,
        ]);
    }

    private function tonnes(?string $weight): ?string
    {
        if ($weight === null) {
            return null;
        }

        [$decimal, $thousands] = app()->isLocale('fr') ? [',', "\u{00A0}"] : ['.', ','];

        return rtrim(rtrim(number_format((float) $weight, 2, $decimal, $thousands), '0'), $decimal)."\u{00A0}t";
    }

    private function trucks(int $count): ?string
    {
        return $count > 0 ? trans_choice('portail.dashboard.trucks', $count) : null;
    }

    private function route(?string $from, ?string $to): ?string
    {
        return filled($from) || filled($to) ? ($from ?: '…').' → '.($to ?: '…') : null;
    }

    /** @param  list<?string>  $parts */
    private function join(array $parts): string
    {
        return implode(' · ', array_map(fn (string $part) => Str::limit($part, 80), array_filter($parts, filled(...))))
            ?: __('portail.dashboard.subject.none');
    }
}
