<?php

namespace Nasirkhan\LaravelJodit\Tests\Feature;

use Filament\Support\Facades\FilamentAsset;
use Illuminate\Support\Facades\Blade;
use Nasirkhan\LaravelJodit\Filament\Forms\Components\JoditEditor;
use Nasirkhan\LaravelJodit\Tests\TestCase;

class JoditEditorTest extends TestCase
{
    public function test_filament_field_view_is_registered(): void
    {
        $field = JoditEditor::make('content');

        $this->assertSame('jodit::filament.forms.components.jodit-editor', $field->getView());
        $this->assertTrue(view()->exists($field->getView()));
    }

    public function test_filament_alpine_component_is_registered_by_the_package(): void
    {
        $source = FilamentAsset::getAlpineComponentSrc(
            'jodit-editor',
            package: 'nasirkhan/laravel-jodit',
        );

        $this->assertStringContainsString(
            '/js/nasirkhan/laravel-jodit/components/jodit-editor.js',
            $source,
        );
    }

    public function test_filament_view_uses_the_package_alpine_component_and_entangled_state(): void
    {
        $view = file_get_contents(
            dirname(__DIR__, 2).'/resources/views/filament/forms/components/jodit-editor.blade.php',
        );

        $this->assertIsString($view);
        $this->assertStringContainsString('wire:ignore', $view);
        $this->assertStringContainsString('x-load', $view);
        $this->assertStringContainsString('getAlpineComponentSrc(\'jodit-editor\'', $view);
        $this->assertStringContainsString('$entangle', $view);
        $this->assertStringNotContainsString('@stack', $view);
        $this->assertStringNotContainsString('<script', $view);
    }

    public function test_filament_view_exposes_loading_error_and_retry_states(): void
    {
        $view = file_get_contents(
            dirname(__DIR__, 2).'/resources/views/filament/forms/components/jodit-editor.blade.php',
        );

        $this->assertIsString($view);
        $this->assertStringContainsString('x-ref="loading"', $view);
        $this->assertStringContainsString('x-ref="error"', $view);
        $this->assertStringContainsString('x-on:click="initializeEditor"', $view);
        $this->assertStringContainsString("__('jodit::editor.loading')", $view);
        $this->assertStringContainsString("__('jodit::editor.error')", $view);
        $this->assertStringContainsString("__('jodit::editor.retry')", $view);
    }

    public function test_filament_field_evaluates_its_configuration(): void
    {
        $field = JoditEditor::make('content')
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

    public function test_filament_field_normalizes_debounce_values(): void
    {
        $this->assertSame(300, JoditEditor::make('default')->getDebounce());
        $this->assertSame(450, JoditEditor::make('milliseconds')->debounce('450ms')->getDebounce());
        $this->assertSame(3000, JoditEditor::make('seconds')->debounce('3s')->getDebounce());
        $this->assertSame(750, JoditEditor::make('numeric')->debounce(750)->getDebounce());
    }

    public function test_filament_field_appends_buttons_to_the_default_profile(): void
    {
        $defaultButtons = config('jodit.profiles.full');
        $field = JoditEditor::make('content');

        $this->assertSame($field, $field->appendButtons('visualBlocks'));
        $this->assertSame(
            [...$defaultButtons, 'visualBlocks'],
            $field->getButtons(),
        );
    }

    public function test_filament_field_appends_buttons_to_an_explicit_profile_regardless_of_call_order(): void
    {
        $simpleButtons = config('jodit.profiles.simple');

        $this->assertSame(
            [...$simpleButtons, 'visualBlocks'],
            JoditEditor::make('content')
                ->appendButtons('visualBlocks')
                ->profile('simple')
                ->getButtons(),
        );
    }

    public function test_filament_field_appends_buttons_to_an_explicit_button_stack(): void
    {
        $this->assertSame(
            ['bold', 'italic', '|', 'visualBlocks'],
            JoditEditor::make('content')
                ->appendButtons(['|', 'visualBlocks'])
                ->buttons("['bold', 'italic']")
                ->getButtons(),
        );
    }

    public function test_filament_field_accumulates_appended_buttons_without_removing_duplicates(): void
    {
        $field = JoditEditor::make('content')
            ->buttons(['bold'])
            ->appendButtons(fn (): array => ['|', 'bold'])
            ->appendButtons('visualBlocks, |')
            ->appendButtons(null);

        $this->assertSame(
            ['bold', '|', 'bold', 'visualBlocks', '|'],
            $field->getButtons(),
        );
    }

    public function test_empty_appended_buttons_preserve_the_existing_getter_behavior(): void
    {
        $this->assertNull(
            JoditEditor::make('content')
                ->appendButtons(null)
                ->appendButtons(fn (): ?array => null)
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

        $html = Blade::render(<<<'BLADE'
            <x-jodit::editor name="content" />
            <x-jodit::editor name="excerpt" />
            @stack('after-scripts')
        BLADE);

        $joditPosition = strpos($html, config('jodit.cdn_js'));
        $pluginPosition = strpos($html, asset('js/jodit/plugins/statistics.js'));
        $editorPosition = strpos($html, 'Jodit.make');

        $this->assertNotFalse($joditPosition);
        $this->assertNotFalse($pluginPosition);
        $this->assertNotFalse($editorPosition);
        $this->assertLessThan($pluginPosition, $joditPosition);
        $this->assertLessThan($editorPosition, $pluginPosition);
        $this->assertSame(1, substr_count($html, asset('js/jodit/plugins/statistics.js')));
        $this->assertSame(1, substr_count($html, 'https://cdn.example.com/custom-plugin.js'));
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

        $html = Blade::render(<<<'BLADE'
            <x-jodit::editor name="content" />
            <x-jodit::editor name="excerpt" />
            @stack('after-scripts')
        BLADE);

        $joditPosition = strpos($html, config('jodit.cdn_js'));
        $languagePosition = strpos($html, asset('js/jodit/langs/sk_sk.js'));
        $pluginPosition = strpos($html, asset('js/jodit/plugins/statistics.js'));
        $editorPosition = strpos($html, 'Jodit.make');

        $this->assertNotFalse($joditPosition);
        $this->assertNotFalse($languagePosition);
        $this->assertNotFalse($pluginPosition);
        $this->assertNotFalse($editorPosition);
        $this->assertLessThan($languagePosition, $joditPosition);
        $this->assertLessThan($pluginPosition, $languagePosition);
        $this->assertLessThan($editorPosition, $pluginPosition);
        $this->assertSame(1, substr_count($html, asset('js/jodit/langs/sk_sk.js')));
        $this->assertSame(1, substr_count($html, 'https://cdn.example.com/jodit/langs/sk_sk.js'));
    }

    public function test_empty_custom_language_scripts_preserve_editor_rendering(): void
    {
        config()->set('jodit.language_scripts', []);

        $html = Blade::render(<<<'BLADE'
            <x-jodit::editor name="content" />
            @stack('after-scripts')
        BLADE);

        $this->assertStringContainsString(config('jodit.cdn_js'), $html);
        $this->assertStringContainsString('Jodit.make', $html);
    }

    public function test_plugins_can_be_disabled_for_one_editor_instance(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-jodit::editor name="content" :disable-plugins="['statistics', 'customButtons']" />
            @stack('after-scripts')
        BLADE);

        $this->assertStringContainsString(
            'var DISABLE_PLUGINS  = ["statistics","customButtons"];',
            $html,
        );
        $this->assertStringContainsString(
            'cfg.disablePlugins = DISABLE_PLUGINS;',
            $html,
        );
    }
}
