<?php

namespace Nasirkhan\LaravelJodit\Support;

class JoditAssets
{
    private const PUBLIC_DIRECTORY = 'vendor/laravel-jodit';

    /**
     * Resolve the CDN-first, local-fallback asset configuration for JavaScript.
     *
     * @return array<string, mixed>
     */
    public static function configuration(): array
    {
        return [
            'stylesheet' => [
                'cdnUrl' => config('jodit.cdn_css'),
                'localUrl' => self::url('jodit.min.css'),
            ],
            'jodit' => [
                'cdnUrls' => self::configuredUrls(config('jodit.cdn_js')),
                'localUrls' => [self::url('jodit.min.js')],
            ],
            'beautify' => [
                'cdnUrls' => self::configuredUrls(config('jodit.beautify_cdn_urls_js', [])),
                'localUrls' => [self::url('beautify.min.js')],
                'options' => config('jodit.beautify_html_options', []),
            ],
            'ace' => [
                'cdnUrls' => self::configuredUrls(config('jodit.ace_cdn_urls_js', [])),
                'localUrls' => [self::url('ace.min.js')],
            ],
            'aceWorker' => [
                'cdnUrl' => config('jodit.ace_worker_cdn_url'),
                'localUrl' => self::url('worker-html.js'),
            ],
        ];
    }

    /**
     * @param  string|array<int, string>|null  $urls
     * @return array<int, string>
     */
    private static function configuredUrls(string|array|null $urls): array
    {
        return array_values(array_unique(array_filter((array) $urls)));
    }

    private static function url(string $file): string
    {
        return asset(self::PUBLIC_DIRECTORY.'/'.$file);
    }
}
