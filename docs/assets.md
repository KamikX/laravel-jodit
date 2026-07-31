# Front-end assets

The package ships pre-built browser assets, so applications using it do not
need to install Jodit, js-beautify, Ace, or run Vite themselves.

## How loading works

The package build is stored in `dist/` and published into the Laravel
application at `public/vendor/laravel-jodit/`.

By default, all assets are loaded from that local public directory. Optional
CDN URLs can be set in `config/jodit.php`:

```php
'cdn_css' => null,
'cdn_js' => null,
'beautify_cdn_urls_js' => [],
'ace_cdn_urls_js' => [],
'ace_worker_cdn_url' => null,
```

When a CDN value is present, the loader tries it first and falls back to the
published local file if it fails. Scripts are deduplicated and loaded in this
order: Jodit, js-beautify, Ace, custom languages, and custom plugins.

Ace is used for Jodit's source mode. js-beautify formats the HTML displayed in
that mode.

## Application commands

Publish or update the pre-built assets after installing or upgrading the
Composer package:

```bash
php artisan vendor:publish --tag=jodit-assets --force
```

Publish the configuration when customization is needed:

```bash
php artisan vendor:publish --tag=jodit-config
```

After changing cached configuration, clear the application caches:

```bash
php artisan optimize:clear
```

If an asset returns HTTP 404, run the `jodit-assets` publish command again and
confirm that files exist under `public/vendor/laravel-jodit/`.

## Maintainer commands

Install the exact JavaScript dependencies from `package-lock.json`:

```bash
npm ci
```

Rebuild all committed files in `dist/`:

```bash
npm run build
```

Run the JavaScript asset and fallback tests:

```bash
npm test
```

Verify that a fresh build matches the committed `dist/` output:

```bash
npm run build:check
```

Run the PHP package tests:

```bash
vendor/bin/phpunit
```

When updating a JavaScript dependency, rebuild `dist/`, run both test suites,
inspect the generated changes, and commit `package.json`, `package-lock.json`,
and the updated `dist/` files together.
