<?php

namespace KamikX\LaravelJodit\Support;

use Illuminate\Support\Facades\Log;

final class JoditConfiguration
{
    /**
     * Resolve the global defaults, an optional preset, and per-instance options.
     */
    public static function resolve(?string $preset = null, array $options = []): array
    {
        $resolved = (array) config('jodit.defaults', []);
        $presetName = $preset ?? config('jodit.default_preset');

        if ($presetName !== null && $presetName !== '') {
            $presets = (array) config('jodit.presets', []);

            if (isset($presets[$presetName]) && is_array($presets[$presetName])) {
                $resolved = self::merge($resolved, $presets[$presetName]);
            } else {
                Log::warning('Unknown Laravel Jodit preset; using editor defaults.', [
                    'preset' => $presetName,
                ]);
            }
        }

        return self::merge($resolved, $options);
    }

    /**
     * Recursively merge maps while replacing list values in full.
     */
    public static function merge(array $base, array $overrides): array
    {
        foreach ($overrides as $key => $value) {
            if (
                is_array($value)
                && isset($base[$key])
                && is_array($base[$key])
                && ! array_is_list($value)
                && ! array_is_list($base[$key])
            ) {
                $base[$key] = self::merge($base[$key], $value);

                continue;
            }

            $base[$key] = $value;
        }

        return $base;
    }
}
