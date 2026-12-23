<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Observatory\ApplyIndicatorImport;
use App\Actions\Observatory\DeleteIndicator;
use App\Actions\Observatory\PreviewIndicatorImport;
use App\Actions\Observatory\SaveIndicator;
use App\Enums\TransportMode;
use App\Exceptions\PortailException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PreviewIndicatorImportRequest;
use App\Http\Requests\Admin\SaveIndicatorRequest;
use App\Models\Indicator;
use App\Support\Admin\IndicatorSheet;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Indicateurs de l'Observatoire (rôle editor) : liste filtrée, saisie et modification (SaveIndicator), suppression
 * définitive (DeleteIndicator), import CSV en deux temps (PreviewIndicatorImport, puis ApplyIndicatorImport). Aucune
 * valeur n'est saisie à la place de l'OIC.
 */
class IndicatorController extends Controller
{
    private const PER_PAGE = 50;

    public function index(Request $request): View
    {
        $filter = fn (string $key) => is_string($value = $request->query($key)) ? trim($value) : '';
        $mode = TransportMode::tryFrom($filter('mode'));
        $keys = $this->keys();
        $key = array_key_exists($filter('indicateur'), $keys) ? $filter('indicateur') : '';
        $period = fn (string $name) => preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $filter($name)) ? $filter($name) : '';
        [$from, $to] = [$period('du'), $period('au')];

        $indicators = Indicator::query()
            ->when($mode, fn (Builder $query) => $query->where('mode', $mode))
            ->when($key !== '', fn (Builder $query) => $query->where('key', $key))
            ->when($from !== '', fn (Builder $query) => $query->where('period', '>=', $from))
            ->when($to !== '', fn (Builder $query) => $query->where('period', '<=', $to))
            ->orderBy('mode')->orderBy('key')->orderByDesc('period')->orderBy('id')
            ->paginate(self::PER_PAGE)->withQueryString();

        return view('admin.observatory.indicators.index', [
            'indicators' => $indicators,
            'modes' => TransportMode::options(),
            'mode' => $mode,
            'keys' => $keys,
            'key' => $key,
            'from' => $from,
            'to' => $to,
            'filtered' => $mode !== null || $key !== '' || $from !== '' || $to !== '',
        ]);
    }

    public function create(): View
    {
        return view('admin.observatory.indicators.form', ['indicator' => null, 'modes' => TransportMode::options()]);
    }

    public function store(SaveIndicatorRequest $request, SaveIndicator $action): RedirectResponse
    {
        $indicator = $action->handle($request->user(), $request->indicator());

        return redirect()->route('admin.observatory.indicators.index', ['indicateur' => $indicator->key])
            ->with('success', 'Valeur enregistrée : '.$indicator->label_fr.', '.IndicatorSheet::period($indicator->period).'.');
    }

    public function edit(Indicator $indicator): View
    {
        return view('admin.observatory.indicators.form', ['indicator' => $indicator, 'modes' => TransportMode::options()]);
    }

    public function update(SaveIndicatorRequest $request, Indicator $indicator, SaveIndicator $action): RedirectResponse
    {
        $indicator = $action->handle($request->user(), $request->indicator(), $indicator);
        $changed = $indicator->wasChanged();

        return redirect()->route('admin.observatory.indicators.index', ['indicateur' => $indicator->key])
            ->with($changed ? 'success' : 'info', $changed ? 'Valeur modifiée : '.$indicator->label_fr.', '.IndicatorSheet::period($indicator->period).'.' : 'Aucune modification.');
    }

    public function destroy(Request $request, Indicator $indicator, DeleteIndicator $action): RedirectResponse
    {
        $action->handle($indicator, $request->user());

        return redirect()->route('admin.observatory.indicators.index')
            ->with('success', 'Valeur supprimée définitivement : '.$indicator->label_fr.', '.IndicatorSheet::period($indicator->period).'.');
    }

    public function import(): View
    {
        return view('admin.observatory.indicators.import', ['preview' => null]);
    }

    /** Premier temps : l'aperçu est rendu aussitôt (rien n'est écrit), sous un jeton gardé pour l'agent. */
    public function preview(PreviewIndicatorImportRequest $request, PreviewIndicatorImport $action): View
    {
        return view('admin.observatory.indicators.import', [
            'preview' => $action->handle($request->user(), $request->file('file')),
            'fileName' => $request->file('file')->getClientOriginalName(),
        ]);
    }

    /** Second temps. Refus `observatory.import_outdated` et `observatory.import_expired` : retour à l'import, avec le message. */
    public function apply(Request $request, ApplyIndicatorImport $action): RedirectResponse
    {
        $token = $request->input('token');

        try {
            $count = $action->handle($request->user(), is_string($token) ? $token : '');
        } catch (PortailException $e) {
            return redirect()->route('admin.observatory.indicators.import')->with('error', $e->getMessage());
        }

        $lines = fn (int $count, string $word) => $count.' ligne'.($count > 1 ? 's' : '').' '.$word.($count > 1 ? 's' : '');

        return redirect()->route('admin.observatory.indicators.index')
            ->with('success', 'Import enregistré : '.$lines($count['created'], 'créée').', '.$lines($count['replaced'], 'remplacée').'.');
    }

    /** @return array<string, string> clé => « libellé (clé) », pour le filtre */
    private function keys(): array
    {
        return Indicator::query()->toBase()->select('key')->selectRaw('max(label_fr) as label')->groupBy('key')->orderBy('key')
            ->get()->mapWithKeys(fn ($row) => [$row->key => $row->label.' ('.$row->key.')'])->all();
    }
}
