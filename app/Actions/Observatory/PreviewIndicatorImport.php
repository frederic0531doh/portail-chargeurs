<?php

namespace App\Actions\Observatory;

use App\Models\Indicator;
use App\Models\User;
use App\Support\Observatory\IndicatorCsv;
use App\Support\Observatory\IndicatorFields;
use App\Support\Observatory\IndicatorImportPreview;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Premier temps de l'import CSV : analyse le fichier et rend un aperçu (lignes valides, erreurs par ligne, valeurs
 * remplacées), gardé `portail.observatory.import_ttl_minutes` pour l'agent. Rien n'est écrit dans `indicators`.
 */
class PreviewIndicatorImport
{
    public const CACHE_PREFIX = 'observatory-import:';

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return ['file' => ['bail', 'required', 'file', 'max:'.config('portail.observatory.import_max_kb'), 'extensions:csv,txt']];
    }

    public function handle(User $by, UploadedFile $file): IndicatorImportPreview
    {
        Gate::forUser($by)->authorize('import', Indicator::class);
        Validator::make(['file' => $file], self::rules())->validate();

        $csv = new IndicatorCsv((string) file_get_contents($file->getRealPath()));
        [$rows, $errors, $fileErrors] = $this->analyse($csv);
        $preview = new IndicatorImportPreview((string) Str::uuid(), $rows, $errors, $fileErrors, $csv->encoding, $csv->delimiter);

        if ($preview->canBeApplied()) {
            Cache::put(self::CACHE_PREFIX.$preview->token, ['user_id' => $by->getKey(), 'rows' => $rows, 'errors' => count($errors)],
                now()->addMinutes((int) config('portail.observatory.import_ttl_minutes')));
        }

        return $preview;
    }

    /** @return array{0: list<array<string, mixed>>, 1: array<int, list<string>>, 2: list<string>} */
    private function analyse(IndicatorCsv $csv): array
    {
        $records = $csv->records();
        $header = $records->current();

        if ($header === null) {
            return [[], [], [__('domain.indicator_import_empty')]];
        }

        $columns = array_map(fn (string $name) => Str::lower(Str::trim($name)), $header);
        $unknown = array_diff($columns, IndicatorFields::FIELDS);
        $missing = array_diff(IndicatorFields::REQUIRED, $columns);

        if ($unknown !== [] || $missing !== [] || count(array_unique($columns)) !== count($columns)) {
            return [[], [], [__('domain.indicator_import_header', ['columns' => implode(';', IndicatorFields::REQUIRED)])]];
        }

        $rows = [];
        $errors = [];
        $seen = [];
        $max = (int) config('portail.observatory.import_max_rows');
        $records->next();

        for (; $records->valid(); $records->next()) {
            $line = $records->key();

            if (count($rows) + count($errors) >= $max) {
                return [[], [], [__('domain.indicator_import_too_many', ['max' => $max])]];
            }

            $cells = $records->current();

            if (count($cells) !== count($columns)) {
                $errors[$line] = [__('domain.indicator_import_columns', ['expected' => count($columns), 'found' => count($cells)])];

                continue;
            }

            $data = IndicatorFields::normalize(array_combine($columns, $cells));
            $validator = Validator::make($data, IndicatorFields::rules(), IndicatorFields::messages());

            if ($validator->fails()) {
                $errors[$line] = $validator->errors()->all();

                continue;
            }

            $identity = $data['mode'].'|'.$data['key'].'|'.$data['period'];

            if (isset($seen[$identity])) {
                $errors[$line] = [__('domain.indicator_import_duplicate', ['line' => $seen[$identity]])];

                continue;
            }

            $seen[$identity] = $line;
            $rows[] = ['line' => $line, ...array_fill_keys(IndicatorFields::FIELDS, null), ...$data, 'value' => Indicator::normalizeValue($data['value'])];
        }

        return [$this->withPrevious($rows), $errors, []];
    }

    /**
     * Valeur existante pour le même `mode`, `key` et `period`, lue par lots.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function withPrevious(array $rows): array
    {
        $existing = [];

        foreach (array_chunk($rows, 500) as $chunk) {
            Indicator::query()->whereIn('key', array_unique(array_column($chunk, 'key')))
                ->whereIn('period', array_unique(array_column($chunk, 'period')))
                ->get(['mode', 'key', 'period', 'value'])
                ->each(function (Indicator $indicator) use (&$existing) {
                    $existing[$indicator->mode->value.'|'.$indicator->key.'|'.$indicator->period] = Indicator::normalizeValue((string) $indicator->getRawOriginal('value'));
                });
        }

        return array_map(fn (array $row) => [...$row, 'previous' => $existing[$row['mode'].'|'.$row['key'].'|'.$row['period']] ?? null], $rows);
    }
}
