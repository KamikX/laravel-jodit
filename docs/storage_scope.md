# Storage scopes

Storage scopes isolate every Jodit editor instance to a specific Laravel
filesystem disk and base path. The built-in connector treats the scoped base
path as the file browser root and rejects attempts to access its parent.

## Configuration

Enable scope validation in `config/jodit.php`:

```php
'disk' => 'public',
'base_path' => 'uploads',
'user_directory' => false,
'require_storage_scope' => true,
```

`require_storage_scope` defaults to `true`, including when the key is missing
from an older published configuration. Keep it enabled when using the built-in
connector.

Configure an exact root for a Filament field with `disk()` and `basePath()`:

```php
use KamikX\LaravelJodit\Filament\Forms\Components\JoditEditor;

JoditEditor::make('description')
    ->disk('public')
    ->basePath('uploads/quality');
```

Both methods accept closures:

```php
JoditEditor::make('description')
    ->disk(fn (): string => 's3')
    ->basePath(fn (): string => 'images/demo-app');
```

The equivalent Blade component configuration is:

```blade
<x-jodit::editor
    name="description"
    disk="public"
    base-path="uploads/quality"
/>
```

The base path is relative to the selected filesystem disk. It is not an
absolute operating-system path.

## Path resolution

The package resolves the effective storage root in this order:

1. The field's `disk()` value, or `jodit.disk` when it is not set.
2. The field's exact `basePath()` value when provided.
3. Otherwise, `jodit.base_path` with the legacy `directory()` value appended.
4. When `user_directory` is enabled and a user is authenticated,
   `users/{user-id}` is appended to the result.

For example, with a global base path of `uploads`:

| Field configuration | Effective root |
|---|---|
| No override | `uploads` |
| `directory('articles')` | `uploads/articles` |
| `basePath('uploads/quality')` | `uploads/quality` |
| `basePath('uploads/quality')` and `directory('ignored')` | `uploads/quality` |
| `basePath('uploads/quality')` with `user_directory` enabled | `uploads/quality/users/{user-id}` |

`basePath()` always takes precedence over `directory()`.

## How the scope works

During server-side rendering, the component creates an opaque encrypted token
containing:

```text
version
disk
base_path
```

The token is encrypted and authenticated by Laravel using the application's
`APP_KEY`. It is passed to Jodit as `storage_scope` and included in uploads and
all file browser actions, including listing, creating, renaming, moving,
removing, resizing, and cropping.

The connector decrypts the token and uses only its disk and base path. With
scope validation enabled, request parameters such as `disk`, `base_path`, and
`directory` cannot override the signed values.

Paths sent by Jodit remain relative to the scoped root. The connector:

- displays the scoped root as `/`;
- omits the `..` entry at the scoped root;
- rejects parent traversal, null bytes, Windows drive paths, and unsafe file or
  folder names;
- validates that the selected disk exists in `config/filesystems.php`;
- applies the same boundary to read and write operations.

A storage scope restricts filesystem location; it does not replace route
authorization. Keep authentication, authorization, CSRF, and throttling
middleware on the connector route. Scopes do not expire and are not bound to a
specific user, so they should not be logged, exposed outside the application,
or treated as public identifiers.

## Manual scope generation

The supplied Blade and Filament components generate scopes automatically.
Generate one manually only for a server-rendered custom integration:

```php
use KamikX\LaravelJodit\Support\StorageScope;

$scope = StorageScope::issue(
    disk: 'public',
    basePath: 'uploads/quality',
);
```

Send it with every connector request:

```php
[
    'action' => 'files',
    'storage_scope' => $scope,
]
```

For legacy directory semantics:

```php
$scope = StorageScope::issue(
    disk: 'public',
    basePath: null,
    directory: 'articles',
);
```

This resolves to `uploads/articles` when `jodit.base_path` is `uploads`.
Generate scopes on the server, never in browser JavaScript.

## Legacy unsigned requests

Setting the following value allows clients that do not send a scope to use the
older unsigned `disk`, `base_path`, and `directory` request parameters:

```php
'require_storage_scope' => false,
```

This mode weakens per-editor isolation because a client can change those
parameters. Use it only as a temporary compatibility measure. A valid scope,
when present, remains authoritative even in legacy mode.

## Deployment after an upgrade

Publish the current package views and assets, refresh Filament assets, and
clear cached configuration from the Laravel application root:

```bash
php artisan vendor:publish --tag=jodit-assets --force
php artisan vendor:publish --tag=jodit-views --force
php artisan filament:assets
php artisan optimize:clear
```

Review locally customized published views before using `--force`, because the
command overwrites them. Finish with a hard browser refresh if the old
JavaScript file is still cached.

## Troubleshooting

### `403 A valid storage scope is required.`

The connector received no `storage_scope` value.

1. Open browser developer tools and inspect the request to the Jodit connector.
2. Confirm that its form data or query contains a non-empty `storage_scope`.
3. Inspect the editor's rendered `x-data`; it should contain a `storageScope`
   value.
4. Republish the package views and assets, run `php artisan filament:assets`,
   clear caches, and hard-refresh the browser.

If `storageScope` exists in the rendered HTML but is absent from file browser
requests, the application is serving an outdated `jodit-editor.js`. Current
builds use Jodit's `prepareData` hook because Jodit creates a separate data
object for each file browser action.

### `403 The storage scope is invalid.`

The token failed decryption or validation. Common causes are:

- the application's `APP_KEY` changed after the page was rendered;
- a token was copied from another environment;
- a cached page contains an old token;
- the request truncated or modified the token.

Reload the page to generate a new scope. Do not persist scope tokens in the
database or reuse them across deployments with different application keys.

### The browser opens in the global root instead of `basePath()`

Inspect the connector request first. With strict validation enabled, it should
contain `storage_scope`; direct `base_path` values are not authoritative.

Also check that every Filament field has a unique name:

```php
JoditEditor::make('short_description');
JoditEditor::make('description');
```

Two fields created with the same name share a state path and derived DOM keys.
This can initialize one editor with the other editor's configuration, including
its global storage root.

For local debugging only, decode a freshly generated token on the server:

```php
use KamikX\LaravelJodit\Support\StorageScope;

$resolved = StorageScope::decode($scope);
// ['disk' => 'public', 'base_path' => 'uploads/quality']
```

Do not add the token itself to application logs.

### Uploads use the right root but file browser actions do not

The uploader and file browser use different Jodit request pipelines. This
usually indicates an outdated Filament JavaScript asset that does not include
the `prepareData` merge. Run the deployment commands above and verify that the
served asset contains both `storage_scope` and `prepareData`.

### `The storage disk [...] is not configured.`

The value passed to `disk()` must be a key in `config/filesystems.php`:

```php
'disks' => [
    'public' => [/* ... */],
    's3' => [/* ... */],
],
```

Clear the configuration cache after adding or renaming a disk.

### `user_directory` is not appended

The user-specific segment is added when the scope is issued and only when
`auth()->check()` is true. Ensure the editor page uses the intended auth guard
and is rendered inside authenticated middleware. A scope generated before
authentication will not gain a user directory later; reload the editor page
after login.

### S3 files upload but URLs do not load

Scope resolution controls the S3 key prefix but not object visibility or URL
generation. Verify the Laravel disk's bucket, endpoint, visibility, URL, and
temporary URL strategy independently. The connector uses Laravel's configured
filesystem URL generation for returned file URLs.
