<?php

namespace KamikX\LaravelJodit\Tests\Feature;

use Filament\Support\Facades\FilamentAsset;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use KamikX\LaravelJodit\Filament\Forms\Components\JoditEditor;
use KamikX\LaravelJodit\JoditServiceProvider;
use KamikX\LaravelJodit\Support\JoditAssets;
use KamikX\LaravelJodit\Support\StorageScope;
use KamikX\LaravelJodit\Tests\TestCase;
use KamikX\LaravelJodit\View\Components\Editor;

class JoditEditorTest extends TestCase
{
    public function test_filament_field_view_is_registered(): void
    {
        $field = JoditEditor::make('content');

        $this->assertSame(
            'jodit::filament.forms.components.jodit-editor',
            $field->getView(),
        );
        $this->assertTrue(view()->exists($field->getView()));
    }

    public function test_blade_component_accepts_an_exact_base_path_and_issues_scope(): void
    {
        $component = new Editor(
            name: 'content',
            disk: 'public',
            directory: 'ignored',
            basePath: 'uploads/sales',
        );

        $this->assertSame('uploads/sales', $component->resolvedBasePath);
        $this->assertSame(
            ['disk' => 'public', 'base_path' => 'uploads/sales'],
            StorageScope::decode($component->storageScope),
        );

        $html = Blade::render(
            '<x-jodit::editor name="content" disk="public" base-path="uploads/sales" /> @stack("after-scripts")',
        );

        $this->assertStringContainsString('storage_scope', $html);
        $this->assertStringContainsString('INSTANCE_BASE_PATH = "uploads\\/sales"', $html);
    }

    public function test_filament_alpine_component_is_registered_by_the_package(): void
    {
        $source = FilamentAsset::getAlpineComponentSrc(
            'jodit-editor',
            package: 'kamikx/laravel-jodit',
        );

        $this->assertStringContainsString(
            '/js/kamikx/laravel-jodit/components/jodit-editor.js',
            $source,
        );
    }

    public function test_filament_view_uses_the_package_alpine_component_and_entangled_state(): void
    {
        $view = file_get_contents(
            dirname(__DIR__, 2).
                '/resources/views/filament/forms/components/jodit-editor.blade.php',
        );

        $this->assertIsString($view);
        $this->assertStringContainsString('wire:ignore', $view);
        $this->assertStringContainsString('x-load', $view);
        $this->assertStringContainsString(
            'getAlpineComponentSrc(\'jodit-editor\'',
            $view,
        );
        $this->assertStringContainsString('$entangle', $view);
        $this->assertStringContainsString('assets: @js($assets)', $view);
        $this->assertStringContainsString(
            'languageScripts: @js($languageScripts)',
            $view,
        );
        $this->assertStringContainsString(
            'pluginScripts: @js($pluginScripts)',
            $view,
        );
        $this->assertStringContainsString(
            "atomicOptions: @js(config('jodit.atomic_options', []))",
            $view,
        );
        $this->assertStringContainsString(
            'allowedMimes: @js($allowedMimes)',
            $view,
        );
        $this->assertStringContainsString('basePath: @js($basePath)', $view);
        $this->assertStringContainsString('storageScope: @js($storageScope)', $view);
        $this->assertStringNotContainsString('@stack', $view);
        $this->assertStringNotContainsString('<script', $view);
    }

    public function test_filament_view_exposes_loading_error_and_retry_states(): void
    {
        $view = file_get_contents(
            dirname(__DIR__, 2).
                '/resources/views/filament/forms/components/jodit-editor.blade.php',
        );

        $this->assertIsString($view);
        $this->assertStringContainsString('x-ref="loading"', $view);
        $this->assertStringContainsString('x-ref="error"', $view);
        $this->assertStringContainsString(
            'x-on:click="initializeEditor"',
            $view,
        );
        $this->assertStringContainsString('jodit::editor.loading', $view);
        $this->assertStringContainsString('jodit::editor.error', $view);
        $this->assertStringContainsString('jodit::editor.retry', $view);
    }

    public function test_local_assets_are_the_default_and_cdn_urls_are_optional(): void
    {
        $assets = JoditAssets::configuration();

        $this->assertNull($assets['stylesheet']['cdnUrl']);
        $this->assertSame([], $assets['jodit']['cdnUrls']);
        $this->assertSame([], $assets['beautify']['cdnUrls']);
        $this->assertSame(
            [
                'indent_size' => 4,
                'indent_char' => ' ',
                'preserve_newlines' => false,
                'max_preserve_newlines' => 1,
                'wrap_line_length' => 120,
                'wrap_attributes' => 'force-aligned',
                'extra_liners' => [],
                'content_unformatted' => ['pre', 'textarea'],
            ],
            $assets['beautify']['options'],
        );
        $this->assertSame([], $assets['ace']['cdnUrls']);
        $this->assertStringEndsWith(
            '/vendor/laravel-jodit/jodit.min.js',
            $assets['jodit']['localUrls'][0],
        );
        $this->assertStringEndsWith(
            '/vendor/laravel-jodit/worker-html.js',
            $assets['aceWorker']['localUrl'],
        );
    }

    public function test_configured_cdn_urls_are_passed_to_the_browser_loader(): void
    {
        config()->set('jodit.cdn_js', 'https://cdn.example.com/jodit.js');
        config()->set('jodit.beautify_cdn_urls_js', [
            'https://cdn.example.com/beautify.js',
            'https://cdn.example.com/beautify-html.js',
        ]);
        config()->set(
            'jodit.ace_cdn_urls_js',
            'https://cdn.example.com/ace.js',
        );
        config()->set('jodit.beautify_html_options', [
            'indent_size' => 2,
            'custom_option' => 'unrestricted',
        ]);

        $assets = JoditAssets::configuration();

        $this->assertSame(
            ['https://cdn.example.com/jodit.js'],
            $assets['jodit']['cdnUrls'],
        );
        $this->assertSame(
            [
                'https://cdn.example.com/beautify.js',
                'https://cdn.example.com/beautify-html.js',
            ],
            $assets['beautify']['cdnUrls'],
        );
        $this->assertSame(
            [
                'indent_size' => 2,
                'custom_option' => 'unrestricted',
            ],
            $assets['beautify']['options'],
        );
        $this->assertSame(
            ['https://cdn.example.com/ace.js'],
            $assets['ace']['cdnUrls'],
        );
    }

    public function test_package_exposes_all_built_assets_through_the_publish_tag(): void
    {
        $paths = ServiceProvider::pathsToPublish(
            JoditServiceProvider::class,
            'jodit-assets',
        );

        $this->assertCount(1, $paths);
        $this->assertSame(
            realpath(dirname(__DIR__, 2).'/dist'),
            realpath(array_key_first($paths)),
        );
        $this->assertSame(
            public_path('vendor/laravel-jodit'),
            array_values($paths)[0],
        );

        foreach (
            [
                'jodit.min.js',
                'jodit.min.css',
                'beautify.min.js',
                'ace.min.js',
                'worker-html.js',
                'laravel-jodit.js',
            ] as $asset
        ) {
            $this->assertFileExists(dirname(__DIR__, 2).'/dist/'.$asset);
        }
    }

    public function test_filament_field_evaluates_its_configuration(): void
    {
        $field = JoditEditor::make('content')
            ->basePath(fn (): string => 'uploads/sales')
            ->buttons(fn (): array => ['bold', 'italic'])
            ->connectorUrl(fn (): string => '/jodit/connector')
            ->debounce(fn (): string => '2s')
            ->directory(fn (): string => 'articles')
            ->disablePlugins(fn (): array => ['statistics'])
            ->disk(fn (): string => 'public')
            ->fileBrowser(fn (): bool => false)
            ->height(fn (): int => 640)
            ->language(fn (): string => 'sk')
            ->profile(fn (): string => 'simple');

        $this->assertSame(['bold', 'italic'], $field->getButtons());
        $this->assertSame('uploads/sales', $field->getBasePath());
        $this->assertSame('/jodit/connector', $field->getConnectorUrl());
        $this->assertSame(2000, $field->getDebounce());
        $this->assertSame('articles', $field->getDirectory());
        $this->assertSame(['statistics'], $field->getDisabledPlugins());
        $this->assertSame('public', $field->getDisk());
        $this->assertFalse($field->hasFileBrowser());
        $this->assertSame(640, $field->getHeight());
        $this->assertSame('sk', $field->getLanguage());
        $this->assertSame('simple', $field->getProfile());
    }

    public function test_editor_presets_and_instance_config_merge_nested_maps_and_replace_lists(): void
    {
        config()->set('jodit.defaults', [
            'height' => 200,
            'uploader' => [
                'insertImageAsBase64URI' => false,
                'imagesExtensions' => ['jpg', 'png'],
            ],
        ]);
        config()->set('jodit.presets.article', [
            'height' => 300,
            'minHeight' => 350,
            'uploader' => [
                'insertImageAsBase64URI' => true,
            ],
        ]);

        $component = new Editor(
            name: 'content',
            preset: 'article',
            config: [
                'height' => 400,
                'minHeight' => 450,
                'uploader' => [
                    'imagesExtensions' => ['webp'],
                ],
            ],
        );

        $this->assertSame(400, $component->resolvedHeight);
        $this->assertSame(400, $component->resolvedMinimumHeight);
        $this->assertSame([
            'height' => 400,
            'uploader' => [
                'insertImageAsBase64URI' => true,
                'imagesExtensions' => ['webp'],
            ],
            'minHeight' => 450,
        ], $component->resolvedConfig);
    }

    public function test_preset_minimum_height_is_used_with_auto_height(): void
    {
        config()->set('jodit.presets.article', [
            'height' => 'auto',
            'minHeight' => 450,
        ]);

        $component = new Editor(name: 'content', preset: 'article');

        $this->assertSame('auto', $component->resolvedHeight);
        $this->assertSame(450, $component->resolvedMinimumHeight);
    }

    public function test_explicit_blade_props_override_instance_config(): void
    {
        $component = new Editor(
            name: 'content',
            height: 500,
            buttons: ['source'],
            language: 'sk',
            config: [
                'height' => 400,
                'buttons' => ['bold'],
                'language' => 'en',
            ],
        );

        $this->assertSame(500, $component->resolvedHeight);
        $this->assertSame(['source'], $component->resolvedButtons);
        $this->assertSame('sk', $component->resolvedLanguage);
    }

    public function test_default_preset_is_used_when_no_instance_preset_is_selected(): void
    {
        config()->set('jodit.default_preset', 'article');
        config()->set('jodit.presets.article', ['toolbarSticky' => false]);

        $component = new Editor(name: 'content');

        $this->assertFalse($component->resolvedConfig['toolbarSticky']);
    }

    public function test_filament_field_evaluates_preset_and_config_closures(): void
    {
        config()->set('jodit.presets.article', [
            'height' => 400,
            'toolbarSticky' => false,
        ]);

        $field = JoditEditor::make('content')
            ->preset(fn (): string => 'article')
            ->config(fn (): array => [
                'height' => 450,
                'spellcheck' => true,
            ])
            ->height(fn (): int => 500);

        $this->assertSame('article', $field->getPreset());
        $this->assertSame(500, $field->getHeight());
        $this->assertSame(450, $field->getConfig()['height']);
        $this->assertFalse($field->getConfig()['toolbarSticky']);
        $this->assertTrue($field->getConfig()['spellcheck']);
    }

    public function test_unknown_preset_logs_a_warning_and_uses_defaults(): void
    {
        Log::spy();

        $component = new Editor(name: 'content', preset: 'missing');

        $this->assertSame(config('jodit.defaults'), $component->resolvedConfig);
        Log::shouldHaveReceived('warning')
            ->once()
            ->with('Unknown Laravel Jodit preset; using editor defaults.', [
                'preset' => 'missing',
            ]);
    }

    public function test_filament_field_accepts_auto_height(): void
    {
        $this->assertSame(
            'auto',
            JoditEditor::make('content')->height('auto')->getHeight(),
        );
    }

    public function test_filament_field_normalizes_debounce_values(): void
    {
        $this->assertSame(300, JoditEditor::make('default')->getDebounce());
        $this->assertSame(
            450,
            JoditEditor::make('milliseconds')->debounce('450ms')->getDebounce(),
        );
        $this->assertSame(
            3000,
            JoditEditor::make('seconds')->debounce('3s')->getDebounce(),
        );
        $this->assertSame(
            750,
            JoditEditor::make('numeric')->debounce(750)->getDebounce(),
        );
    }

    public function test_blade_component_appends_extra_buttons_to_the_resolved_base_buttons(): void
    {
        config()->set('jodit.default_profile', 'full');
        config()->set('jodit.profiles', [
            'full' => ['bold'],
            'simple' => ['italic'],
        ]);

        $html = Blade::render(
            <<<'BLADE'
                <x-jodit::editor name="default" extra-buttons="underline" />
                <x-jodit::editor name="profile" profile="simple" :extra-buttons="['strikethrough']" />
                <x-jodit::editor name="explicit" :buttons="['source']" extra-buttons='["link", "image"]' />
                @stack('after-scripts')
            BLADE
            ,
        );

        $this->assertMatchesRegularExpression(
            '/var BUTTONS\s*= \["bold","underline"\];/',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '/var BUTTONS\s*= \["italic","strikethrough"\];/',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '/var BUTTONS\s*= \["source","link","image"\];/',
            $html,
        );
    }

    public function test_blade_component_passes_atomic_options_to_jodit(): void
    {
        config()->set('jodit.atomic_options', ['controls.font.list']);

        $html = Blade::render(
            <<<'BLADE'
                <x-jodit::editor name="content" />
                @stack('after-scripts')
            BLADE
            ,
        );

        $this->assertMatchesRegularExpression(
            '/var ATOMIC_OPTIONS\s*= \["controls\.font\.list"\];/',
            $html,
        );
        $this->assertStringContainsString(
            'window.LaravelJodit.applyAtomicOptions(',
            $html,
        );
        $this->assertStringContainsString('window.Jodit.atom', $html);
    }

    public function test_allowed_mimes_are_passed_to_both_client_uploaders(): void
    {
        config()->set('jodit.allowed_mimes', 'jpg,pdf');

        $html = Blade::render(
            <<<'BLADE'
                <x-jodit::editor name="content" />
                @stack('after-scripts')
            BLADE
            ,
        );

        $this->assertMatchesRegularExpression(
            '/var ALLOWED_MIMES\s*= "jpg,pdf";/',
            $html,
        );
        $this->assertSame(
            2,
            substr_count($html, 'buildData: uploadGuard.buildData'),
        );
        $this->assertStringContainsString(
            'window.LaravelJodit.restrictUploaderInputs(',
            $html,
        );
    }

    public function test_blade_component_preserves_default_uploader_options(): void
    {
        config()->set('jodit.defaults.uploader.showTabInFileSelector', false);

        $html = Blade::render(
            <<<'BLADE'
                <x-jodit::editor name="content" />
                @stack('after-scripts')
            BLADE
            ,
        );

        $this->assertStringContainsString(
            'cfg.uploader = Object.assign({}, cfg.uploader || {}, {',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '/var DEFAULTS\s*= .*"showTabInFileSelector":false/s',
            $html,
        );
    }

    public function test_filament_field_appends_extra_buttons_to_the_default_profile(): void
    {
        $defaultButtons = config('jodit.profiles.full');
        $field = JoditEditor::make('content');

        $this->assertSame($field, $field->extraButtons('visualBlocks'));
        $this->assertSame(
            [...$defaultButtons, 'visualBlocks'],
            $field->getButtons(),
        );
    }

    public function test_filament_field_resolves_an_explicit_profile_without_extra_buttons(): void
    {
        $this->assertSame(
            config('jodit.profiles.full'),
            JoditEditor::make('content')->profile('full')->getButtons(),
        );

        $this->assertSame(
            config('jodit.profiles.simple'),
            JoditEditor::make('content')->profile('simple')->getButtons(),
        );
    }

    public function test_filament_field_appends_extra_buttons_to_an_explicit_profile_regardless_of_call_order(): void
    {
        $simpleButtons = config('jodit.profiles.simple');

        $this->assertSame(
            [...$simpleButtons, 'visualBlocks'],
            JoditEditor::make('content')
                ->extraButtons('visualBlocks')
                ->profile('simple')
                ->getButtons(),
        );
    }

    public function test_filament_field_appends_extra_buttons_to_an_explicit_button_stack(): void
    {
        $this->assertSame(
            ['bold', 'italic', '|', 'visualBlocks'],
            JoditEditor::make('content')
                ->extraButtons(['|', 'visualBlocks'])
                ->buttons("['bold', 'italic']")
                ->getButtons(),
        );
    }

    public function test_filament_field_accumulates_extra_buttons_without_removing_duplicates(): void
    {
        $field = JoditEditor::make('content')
            ->buttons(['bold'])
            ->extraButtons(fn (): array => ['|', 'bold'])
            ->extraButtons('visualBlocks, |')
            ->extraButtons(null);

        $this->assertSame(
            ['bold', '|', 'bold', 'visualBlocks', '|'],
            $field->getButtons(),
        );
    }

    public function test_empty_extra_buttons_resolve_the_default_profile(): void
    {
        $this->assertSame(
            config('jodit.profiles.full'),
            JoditEditor::make('content')
                ->extraButtons(null)
                ->extraButtons(fn (): ?array => null)
                ->getButtons(),
        );
    }

    public function test_filament_is_only_an_optional_dependency(): void
    {
        $composer = json_decode(
            file_get_contents(dirname(__DIR__, 2).'/composer.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        $this->assertArrayNotHasKey('filament/forms', $composer['require']);
        $this->assertSame('^5.0', $composer['require-dev']['filament/forms']);
        $this->assertArrayHasKey('filament/forms', $composer['suggest']);
    }

    public function test_custom_plugin_scripts_are_loaded_once_before_editor_initialization(): void
    {
        config()->set('jodit.plugin_scripts', [
            'js/jodit/plugins/statistics.js',
            'js/jodit/plugins/statistics.js',
            'https://cdn.example.com/custom-plugin.js',
        ]);

        $html = Blade::render(
            <<<'BLADE'
                <x-jodit::editor name="content" />
                <x-jodit::editor name="excerpt" />
                @stack('after-scripts')
            BLADE
            ,
        );

        $joditPosition = strpos(
            $html,
            $this->jsonUrl(asset('vendor/laravel-jodit/jodit.min.js')),
        );
        $pluginPosition = strpos(
            $html,
            $this->jsonUrl(asset('js/jodit/plugins/statistics.js')),
        );
        $editorPosition = strpos($html, 'Jodit.make');

        $this->assertNotFalse($joditPosition);
        $this->assertNotFalse($pluginPosition);
        $this->assertNotFalse($editorPosition);
        $this->assertLessThan($pluginPosition, $joditPosition);
        $this->assertLessThan($editorPosition, $pluginPosition);
        $this->assertStringContainsString('loadJoditAssets', $html);
    }

    public function test_custom_language_scripts_are_loaded_once_before_plugins_and_editor_initialization(): void
    {
        config()->set('jodit.language_scripts', [
            'js/jodit/langs/sk_sk.js',
            'js/jodit/langs/sk_sk.js',
            'https://cdn.example.com/jodit/langs/sk_sk.js',
        ]);
        config()->set('jodit.plugin_scripts', [
            'js/jodit/plugins/statistics.js',
        ]);

        $html = Blade::render(
            <<<'BLADE'
                <x-jodit::editor name="content" />
                <x-jodit::editor name="excerpt" />
                @stack('after-scripts')
            BLADE
            ,
        );

        $joditPosition = strpos(
            $html,
            $this->jsonUrl(asset('vendor/laravel-jodit/jodit.min.js')),
        );
        $languagePosition = strpos(
            $html,
            $this->jsonUrl(asset('js/jodit/langs/sk_sk.js')),
        );
        $pluginPosition = strpos(
            $html,
            $this->jsonUrl(asset('js/jodit/plugins/statistics.js')),
        );
        $editorPosition = strpos($html, 'Jodit.make');

        $this->assertNotFalse($joditPosition);
        $this->assertNotFalse($languagePosition);
        $this->assertNotFalse($pluginPosition);
        $this->assertNotFalse($editorPosition);
        $this->assertLessThan($languagePosition, $joditPosition);
        $this->assertLessThan($pluginPosition, $languagePosition);
        $this->assertLessThan($editorPosition, $pluginPosition);
        $this->assertStringContainsString('loadJoditAssets', $html);
    }

    public function test_empty_custom_language_scripts_preserve_editor_rendering(): void
    {
        config()->set('jodit.language_scripts', []);

        $html = Blade::render(
            <<<'BLADE'
                <x-jodit::editor name="content" />
                @stack('after-scripts')
            BLADE
            ,
        );

        $this->assertStringContainsString(
            $this->jsonUrl(asset('vendor/laravel-jodit/jodit.min.js')),
            $html,
        );
        $this->assertStringContainsString('window.Jodit.make', $html);
    }

    public function test_blade_component_uses_autosize_by_default(): void
    {
        $html = Blade::render(
            <<<'BLADE'
                <x-jodit::editor name="content" />
                @stack('after-scripts')
            BLADE
            ,
        );

        $this->assertSame('auto', config('jodit.defaults.height'));
        $this->assertMatchesRegularExpression(
            '/var HEIGHT\s*= "auto";/',
            $html,
        );
        $this->assertStringContainsString(
            'min-height: 200px; width: 100%',
            $html,
        );
        $this->assertStringNotContainsString('min-height: autopx', $html);
    }

    public function test_blade_component_reserves_space_until_the_editor_is_ready_and_exposes_a_retry_fallback(): void
    {
        $html = Blade::render(
            <<<'BLADE'
                <x-jodit::editor name="content" :height="520" wire-model="content" />
                @stack('after-styles')
                @stack('after-scripts')
            BLADE
            ,
        );

        $this->assertStringContainsString('id="jodit_content_wrapper"', $html);
        $this->assertStringContainsString('id="jodit_content_loading"', $html);
        $this->assertStringContainsString('id="jodit_content_error"', $html);
        $this->assertStringContainsString('id="jodit_content_retry"', $html);
        $this->assertStringContainsString('id="jodit_content_stage"', $html);
        $this->assertStringContainsString('wire:ignore', $html);
        $this->assertStringContainsString('aria-busy="true"', $html);
        $this->assertStringContainsString('role="status"', $html);
        $this->assertStringContainsString(
            '@keyframes laravel-jodit-spin',
            $html,
        );
        $this->assertStringContainsString(
            'class="laravel-jodit-loading-spinner"',
            $html,
        );
        $this->assertStringContainsString(
            'animation: laravel-jodit-spin 0.8s linear infinite',
            $html,
        );
        $this->assertStringContainsString(
            'min-height: 520px; width: 100%; visibility: hidden',
            $html,
        );
        $this->assertStringContainsString(__('jodit::editor.loading'), $html);
        $this->assertStringContainsString(__('jodit::editor.error'), $html);
        $this->assertStringContainsString(__('jodit::editor.retry'), $html);
        $this->assertStringContainsString(
            'await editor.waitForReady();',
            $html,
        );
        $this->assertStringContainsString('await waitForNextPaint();', $html);
        $this->assertStringContainsString(
            'if (!isCurrentWrapper(wrapper))',
            $html,
        );
        $this->assertStringContainsString(
            'retry.addEventListener("click", initEditor);',
            $html,
        );
        $this->assertStringContainsString(
            'showFallback(wrapper, loading, error, stage, el);',
            $html,
        );
        $this->assertStringContainsString(
            'syncLivewire(el, event.target.value);',
            $html,
        );
    }

    public function test_plugins_can_be_disabled_for_one_editor_instance(): void
    {
        $html = Blade::render(
            <<<'BLADE'
                <x-jodit::editor name="content" :disable-plugins="['statistics', 'customButtons']" />
                @stack('after-scripts')
            BLADE
            ,
        );

        $this->assertMatchesRegularExpression(
            '/var DISABLE_PLUGINS\s*= \["statistics","customButtons"\];/',
            $html,
        );
        $this->assertStringContainsString(
            'cfg.disablePlugins = DISABLE_PLUGINS;',
            $html,
        );
    }

    private function jsonUrl(string $url): string
    {
        return str_replace('/', '\\/', $url);
    }
}
