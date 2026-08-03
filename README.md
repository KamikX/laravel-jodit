# Laravel Jodit

<p align="center"><img src="https://res.cloudinary.com/dslg1fc8y/image/upload/v1774684410/laravel-jodit-editor-banner_cawmpj.jpg" alt="Laravel Jodit - A WYSIWYG editor package that works seamlessly in plain Blade templates, Blade view components, and Livewire components"></p>


[![Latest Version on Packagist](https://img.shields.io/packagist/v/nasirkhan/laravel-jodit.svg?style=flat-square)](https://packagist.org/packages/nasirkhan/laravel-jodit)
[![Total Downloads](https://img.shields.io/packagist/dt/nasirkhan/laravel-jodit.svg?style=flat-square)](https://packagist.org/packages/nasirkhan/laravel-jodit)
[![StyleCI](https://github.styleci.io/repos/1188646366/shield?branch=main&style=flat-square)](https://github.styleci.io/repos/1188646366)
[![License](https://img.shields.io/packagist/l/nasirkhan/laravel-jodit.svg?style=flat-square)](https://packagist.org/packages/nasirkhan/laravel-jodit)

A Laravel package that integrates the [Jodit](https://xdsoft.net/jodit/) WYSIWYG editor via a reusable Blade component. Works seamlessly in plain Blade templates, Blade view components, and Livewire components, with a built-in server-side file browser/uploader connector.

This package is used in [Laravel Starter](https://github.com/nasirkhan/laravel-starter) though it is framework-agnostic and can be dropped into any Laravel app.

Packagist: [nasirkhan/laravel-jodit](https://packagist.org/packages/nasirkhan/laravel-jodit)  

---

## Preview

### Jodit Editor in Laravel Starter (Tailwind theme)

![Jodit Editor](https://github.com/user-attachments/assets/c6af5945-cf6a-4582-8af3-66865675a285)

### Jodit Editor File Upload Options

![Jodit Editor](https://github.com/user-attachments/assets/83bfdce3-12cc-4efd-a5c2-0d8d1abc5b8e)

### Jodit Editor File Browser

![Jodit Editor](https://github.com/user-attachments/assets/7ecb1c81-3b01-4df4-819d-14e55df54aba)


## Features

- **One Blade component** — `<x-jodit::editor name="content" />` covers all use cases
- **Livewire-ready** — pass `wire-model` and the editor syncs with your Livewire component
- **File browser + uploads** — bundled connector controller; configurable storage disk and path
- **Local assets by default** — ships Jodit, js-beautify, and Ace; optional CDN URLs use an automatic local fallback
- **Fully configurable** — publish the config to override defaults, CDN URLs, middleware, etc.
- **Flexible toolbar buttons** — supports named profiles, custom button arrays, separators, and dropdown-friendly controls like `align`

## Requirements

- PHP ^8.2
- Laravel ^11.0 || ^12.0 || ^13.0
- `intervention/image ^4.0` — bundled as a dependency; powers image **resize** and **crop** features

## Installation

```bash
composer require nasirkhan/laravel-jodit
```

The service provider is auto-discovered. Publish the pre-built browser assets:

```bash
php artisan vendor:publish --tag=jodit-assets --force
php artisan vendor:publish --tag=jodit-views --force
```

No Node.js or Vite build is required in the consuming Laravel application.
Optionally publish the config:

```bash
php artisan vendor:publish --tag=jodit-config
```

---

## Usage

### 1. Ensure your layout has asset stacks

Your main layout must include the stacks that the component pushes assets into.  
The default stack names are `after-styles` (CSS) and `after-scripts` (JS).  
Add these to your layout if they are not already present:

```blade
{{-- In <head> --}}
@stack('after-styles')

{{-- Before </body> --}}
@stack('after-scripts')
```

You can change the stack names in `config/jodit.php`.

### 2. Drop the component into any form

**Plain Blade**
```blade
<x-jodit::editor name="content" :value="old('content', $post->content ?? '')" />
```

**With required + placeholder**
```blade
<x-jodit::editor
    name="content"
    :value="old('content')"
    placeholder="Write your post here…"
    :required="true"
/>
```

**Livewire — two-way sync**
```blade
<x-jodit::editor name="content" :value="$content" wire-model="content" />
```

Inside a Livewire component the wrapper is automatically set to `wire:ignore` so Livewire's DOM diffing does not destroy the editor. Changes are flushed back to the Livewire component via the JavaScript API with a 300 ms debounce.

**Disable file browser**
```blade
<x-jodit::editor name="excerpt" :file-browser="false" />
```

**Autosize (default), custom height, and connector URL**

Jodit grows with its content by default. No height option is required:

```blade
<x-jodit::editor name="body" />
```

For a global setting, keep `'defaults.height' => 'auto'` in `config/jodit.php`.
You may also set `'defaults.minHeight' => 300` to change the initial minimum
height without disabling autosize.

Set a fixed height for one editor when needed:

```blade
<x-jodit::editor
    name="body"
    :height="600"
    connector-url="{{ route('admin.jodit.connector') }}"
/>
```

### 3. Use the optional Filament 5 field

The package does not install Filament. If your application does not already use
Filament 5, install the Forms package first:

```bash
composer require filament/forms:^5.0
```

Import the optional field in your Filament resource or form schema:

```php
use Nasirkhan\LaravelJodit\Filament\Forms\Components\JoditEditor;

JoditEditor::make('content')
    ->profile('simple')
    ->disk('public')
    ->basePath('uploads/sales')
    ->extraButtons('visualBlocks')
    ->fileBrowser(true)
    ->height(800)
    ->columnSpanFull()
    ->required();
```

Use `extraButtons()` to add one or more toolbar buttons without replacing the
selected or default profile. Multiple calls are appended in order.

Using `JoditEditor` without `filament/forms` installed throws a descriptive
exception with the required Composer command. Plain Blade and Livewire usage
remain available without Filament.

### Per-editor storage roots

Use `disk` together with `base-path` to give each editor its own exact storage
root. The file browser presents that path as `/` and cannot navigate above it:

```blade
<x-jodit::editor
    name="content"
    disk="s3"
    base-path="images/demo-app"
/>
```

The equivalent Filament configuration supports closures:

```php
JoditEditor::make('content')
    ->disk(fn (): string => 'public')
    ->basePath(fn (): string => 'uploads/sales');
```

The older `directory` option remains supported. When `base-path` is omitted,
it is appended below the global `jodit.base_path`. An explicit `base-path`
takes precedence over `directory`. If `user_directory` is enabled, its user
segment is appended to the resulting root in both cases.

The bundled connector receives the effective disk and root through an opaque,
encrypted `storage_scope`. Keep `require_storage_scope` enabled so request
parameters cannot be changed to access another disk or root. Disable it only
temporarily for a legacy client that does not use the package components.

---

## Component Props

| Prop | Type | Default | Description |
|---|---|---|---|
| `name` | string | — | `<textarea name>` / form field name (required) |
| `id` | string | `jodit_{name}` | Custom HTML id for the textarea |
| `value` | string | `''` | Initial HTML content |
| `placeholder` | string | `null` | Textarea placeholder |
| `class` | string | `''` | Extra CSS classes on the textarea |
| `height` | int\|string | config default (`auto`) | Editor height in pixels or `auto` |
| `file-browser` | bool | `true` | Enable Jodit file browser / uploader |
| `connector-url` | string | auto from config | Override the connector endpoint URL |
| `disk` | string | config default | Laravel filesystem disk used by this editor |
| `directory` | string | `null` | Subdirectory appended below the configured global base path |
| `base-path` | string | `null` | Exact storage root for this editor; takes precedence over `directory` |
| `wire-model` | string | `null` | Livewire model property to keep in sync |
| `required` | bool | `false` | Add `required` attribute to the textarea |
| `buttons` | array\|string | config default | Custom toolbar button list (see [Buttons Reference](#buttons-reference)) |
| `extra-buttons` | array\|string | `null` | Toolbar buttons appended to the explicit buttons or selected/default profile |
| `debounce` | int | `300` | Livewire sync debounce in milliseconds |
| `disable-plugins` | array\|string | `null` | Plugin names disabled only for this editor instance |
| `language` | string | config default | Jodit UI language registered by Jodit or a custom language script |

### Passing buttons

You can pass the `buttons` prop as a **PHP array** (`:buttons=`), a **JSON string**, or a **PHP-style array string**:

```blade
{{-- PHP array (recommended) --}}
<x-jodit::editor name="content" :buttons="['bold', 'italic', 'underline', '|', 'link', 'image']" />

{{-- PHP-style array string (no colon prefix needed) --}}
<x-jodit::editor name="content" buttons="['bold', 'italic', 'underline', '|', 'link', 'image']" />

{{-- JSON string --}}
<x-jodit::editor name="content" buttons='["bold", "italic", "underline", "|", "link", "image"]' />
```

Use `extra-buttons` to extend the explicit button list or selected/default profile:

```blade
<x-jodit::editor name="content" profile="simple" :extra-buttons="['visualBlocks']" />
```

### Common toolbar examples

Use `align` when you want a single alignment dropdown instead of separate `left`, `center`, `right`, and `justify` buttons:

```blade
<x-jodit::editor
    name="content"
    :buttons="['bold', 'italic', '|', 'align', '|', 'ul', 'ol', '|', 'link', 'image']"
/>
```

Use the package's richer preset when you want the full toolbar profile:

```blade
<x-jodit::editor name="content" profile="full" />
```

### Custom languages

Register one or more standalone JavaScript language files globally. Local asset
paths and absolute URLs are supported:

```php
// config/jodit.php
'language_scripts' => [
    'js/jodit/langs/sk_sk.js',
    'https://cdn.example.com/jodit/langs/another_language.js',
],

'language' => 'sk_sk,
```

A standalone language file registers its translations after Jodit is loaded:

```js
// public/js/jodit/langs/sk_sk.js
Jodit.lang.sk_sk = {
    Bold: 'Tučné',
    Italic: 'Kurzíva',
    Cancel: 'Zrušiť',
    Apply: 'Použiť',
};
```

The configured language is used globally. You can also select a registered
language for an individual Blade editor:

```blade
<x-jodit::editor name="content" language="sk_sk" />
```

Or for a Filament field:

```php
JoditEditor::make('content')
    ->language('sk_sk');
```

Language scripts are loaded once per page, after Jodit and before custom
plugins and editor initialization. Jodit's repository files, such as
[`src/langs/cs_cz.js`](https://github.com/xdan/jodit/blob/master/src/langs/cs_cz.js),
are source modules with internal imports and may not work directly in a
browser. Use a browser-ready build or a standalone file that registers the
dictionary through `Jodit.lang`.

### Custom plugins

Register one or more standalone JavaScript plugin files globally:

```php
// config/jodit.php
'plugin_scripts' => [
    'js/jodit/plugins/statistics.js',
    'js/jodit/plugins/custom-buttons.js',
],
```

Each file must register its plugin after Jodit is loaded:

```js
Jodit.plugins.add('statistics', {
    init(editor) {
        editor.events.on('change.statistics', () => {
            console.log(editor.value.length);
        });
    },

    destruct(editor) {
        editor.events.off('.statistics');
    },
});
```

Plugin scripts are loaded once per page before the editors are initialized.
Disable a globally registered plugin for a specific Blade editor with:

```blade
<x-jodit::editor
    name="content"
    :disable-plugins="['statistics']"
/>
```

Or for a Filament field:

```php
JoditEditor::make('content')
    ->disablePlugins(['statistics']);
```

---

## Configuration

```php
// config/jodit.php (after publishing)

return [
    // Local published assets are used when these optional overrides are empty.
    // A configured CDN is tried first and falls back to the local build on error.
    'cdn_css' => null,
    'cdn_js'  => null,

    // Each list is loaded in order and must expose the corresponding browser global.
    'beautify_cdn_urls_js' => [], // window.html_beautify
    'ace_cdn_urls_js'      => [], // window.ace
    'ace_worker_cdn_url'   => null,

    // Passed directly to js-beautify; all upstream options are supported.
    'beautify_html_options' => [
        'indent_size'           => 4,
        'indent_char'           => ' ',
        'preserve_newlines'     => false,
        'max_preserve_newlines' => 1,
        'wrap_line_length'      => 120,
        'wrap_attributes'       => 'force-aligned',
        'extra_liners'          => [],
        'content_unformatted'   => ['pre', 'textarea'],
    ],

    // Custom languages, loaded once after Jodit and before custom plugins
    'language_scripts' => [
        'js/jodit/langs/sk_sk.js',
        'https://cdn.example.com/jodit/langs/another_language.js',
    ],

    // Default Jodit UI language
    'language' => 'sk_sk',

    // Custom plugins, loaded once after Jodit and before editor initialization
    'plugin_scripts' => [
        'js/jodit/plugins/statistics.js',
    ],

    // Asset stacks used by the Blade component
    'assets' => [
        'styles_stack'  => 'after-styles',
        'scripts_stack' => 'after-scripts',
    ],

    // Connector route settings
    'route' => [
        'enabled'    => true,
        'prefix'     => 'jodit',
        'name'       => 'jodit.connector',
        'middleware' => ['web', 'auth'],
    ],

    // Storage
    'disk'      => 'public',
    'base_path' => 'uploads',
    'user_directory' => false,
    'require_storage_scope' => true,

    // Upload constraints
    'max_file_size'  => 10240,   // kilobytes
    'allowed_mimes'  => 'jpeg,jpg,png,gif,webp,avif,svg,pdf,doc,docx,xls,xlsx,zip,txt',

    // Default editor options (passed directly to Jodit)
    'defaults' => [
        'height'               => 'auto',
        'toolbarSticky'        => true,
        'toolbarButtonSize'    => 'large',
        'showCharsCounter'     => false,
        'showWordsCounter'     => false,
        'showXPathInStatusbar' => false,
        'defaultActionOnPaste' => 'insert_clear_html',
        'beautifyHTML'          => true,
        'sourceEditor'          => 'ace',
    ],

    // Default toolbar buttons
    'buttons' => [
        'bold', 'italic', 'underline', 'strikethrough', '|',
        'left', 'center', 'right', '|',
        'ul', 'ol', '|',
        'font', 'fontsize', 'paragraph', 'brush', '|',
        'link', 'image', 'video', 'file', '|',
        'undo', 'redo',
    ],
];
```

After upgrading the package, republish the versioned local assets:

```bash
php artisan vendor:publish --tag=jodit-assets --force
```

Republish the config as well, or add `require_storage_scope => true` to an
existing published config. The package defaults to strict scope validation
even when that key is absent.

Applications with an older published `config/jodit.php` keep their existing
unpkg URLs and therefore continue to prefer the CDN. Set `cdn_css` and `cdn_js`
to `null` to switch them to the bundled local files.

### Dynamic configuration with Vite assets

When language files, editor styles, or custom plugins are built by Vite, their
final URLs contain generated filenames and cannot be stored directly in
`config/jodit.php`. Resolve them from the Vite manifest in
`AppServiceProvider::boot()` and set the Jodit configuration at runtime:

```php
<?php

namespace App\Providers;

use Illuminate\Foundation\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->configureJoditEditor();
    }

    private function configureJoditEditor(): void
    {
        $skLanguageUrl = app(Vite::class)->asset('resources/js/jodit/sk_sk.js');
        $editorContentStylesheetUrl = app(Vite::class)->asset('resources/sass/editor-content.scss');
        $visualBlocksPluginJsUrl = app(Vite::class)->asset(
            'resources/js/jodit/plugins/visual-blocks/visual-blocks.js'
        );
        $customLayoutsPluginJsUrl = app(Vite::class)->asset(
            'resources/js/jodit/plugins/custom-layouts/custom-layouts.js'
        );

        // Enable iframe mode to isolate the editor content from application styles.
        config()->set('jodit.defaults.iframe', true);

        // Load the custom content stylesheet inside the editor iframe.
        config()->set('jodit.defaults.iframeCSSLinks', [
            $editorContentStylesheetUrl,
        ]);

        // Load the custom language before the editor is initialized.
        config()->set('jodit.language_scripts', [
            $skLanguageUrl,
        ]);

        // Load custom plugins before the editor is initialized.
        config()->set('jodit.plugin_scripts', [
            $visualBlocksPluginJsUrl,
            $customLayoutsPluginJsUrl,
        ]);
    }
}
```

Make sure every path passed to `Vite::asset()` is included in your Vite build
inputs, either directly or through an imported dependency. The example enables
iframe mode to prevent conflicts between application styles (for example,
Tailwind CSS and Bootstrap) and loads `editor-content.scss` inside the iframe.
JavaScript language and plugin files belong in `language_scripts` and
`plugin_scripts`; `iframeCSSLinks` must contain stylesheet URLs only.

### Registering the connector under a custom route

If you want the connector to live under your admin prefix with your own middleware, disable the package route and register it yourself:

```php
// config/jodit.php
'route' => [
    'enabled' => false,
],
```

```php
// routes/web.php
use Nasirkhan\LaravelJodit\Http\Controllers\JoditConnectorController;

Route::middleware(['web', 'auth', 'role:admin'])
    ->prefix('admin')
    ->group(function () {
        Route::any('jodit-connector', [JoditConnectorController::class, 'handle'])
            ->name('backend.jodit.connector');
    });
```

Then tell the component which route to use:

```blade
<x-jodit::editor
    name="content"
    connector-url="{{ route('backend.jodit.connector') }}"
/>
```

Or set a global default in `config/jodit.php`:

```php
'route' => [
    'enabled' => false,
    'name'    => 'backend.jodit.connector',  // used by component when no connector-url prop
],
```

---

## Buttons Reference

Use any of the names below in your `buttons` array. Use `|` as a visual separator between groups.

### Text Formatting

| Name | Description |
|---|---|
| `bold` | Bold |
| `italic` | Italic |
| `underline` | Underline |
| `strikethrough` | Strikethrough |
| `superscript` | Superscript |
| `subscript` | Subscript |
| `eraser` | Clear formatting |

### Alignment

| Name | Description |
|---|---|
| `align` | Alignment dropdown (`left`, `center`, `right`, `justify`) |
| `left` | Align left |
| `center` | Align centre |
| `right` | Align right |
| `justify` | Justify |

### Lists & Indentation

| Name | Description |
|---|---|
| `ul` | Unordered list |
| `ol` | Ordered list |
| `indent` | Increase indent |
| `outdent` | Decrease indent |

### Block / Typography

| Name | Description |
|---|---|
| `paragraph` | Paragraph / Headings (H1–H6) |
| `font` | Font family |
| `fontsize` | Font size |
| `brush` | Text colour & background colour |
| `classSpan` | Apply CSS class to selection |

### Insert

| Name | Description |
|---|---|
| `link` | Insert / edit hyperlink |
| `image` | Insert image |
| `video` | Insert video (embed) |
| `file` | Insert file link |
| `table` | Insert table |
| `hr` | Horizontal rule |
| `symbols` | Special characters |

### Clipboard & History

| Name | Description |
|---|---|
| `undo` | Undo |
| `redo` | Redo |
| `cut` | Cut |
| `copy` | Copy |
| `paste` | Paste |
| `selectall` | Select all |

### View / Utility

| Name | Description |
|---|---|
| `source` | Toggle HTML source view |
| `fullsize` | Toggle fullscreen |
| `preview` | Live preview |
| `print` | Print |
| `find` | Find & replace |
| `spellcheck` | Spell check |
| `speech` | Speech recognition |

### Separators

| Name | Description |
|---|---|
| `\|` | Vertical separator bar |
| `\n` | Line break (start a new toolbar row) |

**Example — compact toolbar:**

```php
'buttons' => [
    'bold', 'italic', 'underline', 'strikethrough', 'eraser', '|',
    'ul', 'ol', '|',
    'paragraph', 'brush', '|',
    'link', 'image', '|',
    'undo', 'redo',
],
```

**Example — full editing toolbar:**

```php
'buttons' => [
    'source', '|',
    'bold', 'italic', 'underline', 'strikethrough', 'superscript', 'subscript', 'eraser', '|',
    'paragraph', 'font', 'fontsize', 'brush', 'classSpan', '|',
    'align', '|',
    'ul', 'ol', 'indent', 'outdent', '|',
    'cut', 'copy', 'paste', 'selectall', '|',
    'link', 'image', 'video', 'file', 'table', 'hr', 'symbols', '|',
    'undo', 'redo', '|',
    'find', 'spellcheck', 'speech', 'preview', 'print', 'fullsize',
],
```

---

## File Manager Backends

The `file_manager.backend` config key controls which file manager is wired up when `file-browser="true"` (the default).

### `builtin` (default)

Uses the package's own connector controller. No extra packages required.

```php
// config/jodit.php
'file_manager' => [
    'backend' => 'builtin',
],
```

### `custom`

Point the editor at any server-side connector that speaks Jodit's filebrowser protocol. Pass the URL via the component's `connector-url` prop, or set `route.name` in the config:

```blade
<x-jodit::editor
    name="content"
    connector-url="{{ route('my.connector') }}"
/>
```

---

## License

MIT
