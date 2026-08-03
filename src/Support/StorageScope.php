<?php

namespace Nasirkhan\LaravelJodit\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;
use JsonException;

class StorageScope
{
    /**
     * Create an opaque token containing the effective storage root.
     */
    public static function issue(?string $disk = null, ?string $basePath = null, ?string $directory = null): string
    {
        $resolvedDisk = $disk ?: (string) config('jodit.disk', 'public');
        self::assertConfiguredDisk($resolvedDisk);

        $resolvedBasePath = $basePath !== null
            ? self::normalizeRoot($basePath)
            : self::join(
                self::normalizeRoot((string) config('jodit.base_path', 'jodit')),
                self::normalizeRoot((string) ($directory ?? '')),
            );

        if (config('jodit.user_directory', false) && auth()->check()) {
            $resolvedBasePath = self::join($resolvedBasePath, 'users/'.auth()->id());
        }

        return Crypt::encryptString(json_encode([
            'version' => 1,
            'disk' => $resolvedDisk,
            'base_path' => $resolvedBasePath,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @return array{disk: string, base_path: string}
     */
    public static function decode(string $token): array
    {
        try {
            $payload = json_decode(Crypt::decryptString($token), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            throw new InvalidArgumentException('The storage scope is invalid.');
        }

        if (
            !is_array($payload)
            || ($payload['version'] ?? null) !== 1
            || !is_string($payload['disk'] ?? null)
            || !is_string($payload['base_path'] ?? null)
        ) {
            throw new InvalidArgumentException('The storage scope is invalid.');
        }

        self::assertConfiguredDisk($payload['disk']);
        $basePath = self::normalizeRoot($payload['base_path']);

        if ($basePath !== $payload['base_path']) {
            throw new InvalidArgumentException('The storage scope contains an invalid base path.');
        }

        return [
            'disk' => $payload['disk'],
            'base_path' => $basePath,
        ];
    }

    public static function normalizeRoot(string $path): string
    {
        $path = rawurldecode($path);
        $path = str_replace('\\', '/', $path);

        if (str_contains($path, "\0") || preg_match('/^[a-zA-Z]:\//', $path)) {
            throw new InvalidArgumentException('The storage base path is invalid.');
        }

        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                throw new InvalidArgumentException('The storage base path may not contain parent traversal.');
            }

            $segments[] = $segment;
        }

        return implode('/', $segments);
    }

    protected static function join(string $basePath, string $path): string
    {
        return trim($basePath.'/'.$path, '/');
    }

    protected static function assertConfiguredDisk(string $disk): void
    {
        if ($disk === '' || !array_key_exists($disk, (array) config('filesystems.disks', []))) {
            throw new InvalidArgumentException("The storage disk [{$disk}] is not configured.");
        }
    }
}
