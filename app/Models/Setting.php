<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Paramètres modifiables dans l'administration. Valeurs par défaut : config/portail.php (`settings`). */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    private const CACHE_KEY = 'portail.settings';

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    /** `Setting::get('links.website')`. Retourne null si la valeur est encore [à fournir]. */
    public static function get(string $path): mixed
    {
        [$key, $rest] = array_pad(explode('.', $path, 2), 2, null);

        $default = config("portail.settings.{$key}");
        $stored = Cache::rememberForever(self::CACHE_KEY, fn () => self::query()->get()->pluck('value', 'key')->all());
        $value = $stored[$key] ?? $default;

        if (is_array($value) && is_array($default)) {
            $value = array_replace($default, $value);
        }

        return $rest === null ? $value : data_get($value, $rest);
    }

    /** Faux si la valeur est absente, vide ou encore notée « [à fournir] ». */
    public static function isProvided(string $path): bool
    {
        $value = self::get($path);

        return is_string($value) && ! in_array(Str::lower(Str::trim($value)), ['', '[à fournir]'], true);
    }

    public static function put(string $key, mixed $value): self
    {
        return self::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
