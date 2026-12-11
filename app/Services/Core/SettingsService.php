<?php

declare(strict_types=1);

namespace App\Services\Core;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * Reads ERP settings: `settings` table override first, then config/erp.php default.
 * Keys are dotted, e.g. "attendance.min_percent". Overrides are cached as one map.
 */
final class SettingsService
{
    public const CACHE_KEY = 'erp.settings';

    /** @var array<string, mixed>|null */
    private ?array $overrides = null;

    public function get(string $key, mixed $default = null): mixed
    {
        $overrides = $this->overrides();

        if (array_key_exists($key, $overrides)) {
            return $overrides[$key];
        }

        return config('erp.'.$key, $default);
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->get($key, $default);

        return is_numeric($value) ? (int) $value : $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        return filter_var($this->get($key, $default), FILTER_VALIDATE_BOOL);
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->overrides()) || config()->has('erp.'.$key);
    }

    public function set(string $key, mixed $value): void
    {
        if (! str_contains($key, '.')) {
            throw new InvalidArgumentException("Setting key [{$key}] must be dotted, e.g. attendance.min_percent.");
        }

        Setting::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'group' => explode('.', $key, 2)[0]],
        );

        $this->flush();
    }

    public function forget(string $key): void
    {
        Setting::query()->where('key', $key)->delete();

        $this->flush();
    }

    public function flush(): void
    {
        $this->overrides = null;
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, mixed>
     */
    public function overrides(): array
    {
        if ($this->overrides !== null) {
            return $this->overrides;
        }

        /** @var array<string, mixed> $map */
        $map = Cache::rememberForever(
            self::CACHE_KEY,
            static fn (): array => Setting::query()->pluck('value', 'key')->all(),
        );

        return $this->overrides = $map;
    }
}
