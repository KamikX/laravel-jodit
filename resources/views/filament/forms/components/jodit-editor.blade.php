@php
    $statePath = $getStatePath();
    $height = $field->getHeight() > 0 ? $field->getHeight() : (int) config('jodit.defaults.height', 400);
    $hasFileBrowser = $field->hasFileBrowser();
    $connectorUrl = $field->getConnectorUrl();
    $language = $field->getLanguage() ?? config('jodit.language');
    $languageScripts = collect(config('jodit.language_scripts', []))->unique()->map(fn (string $script): string => asset($script))->values()->all();
    $pluginScripts = collect(config('jodit.plugin_scripts', []))->unique()->map(fn (string $script): string => asset($script))->values()->all();

    if ($hasFileBrowser && $connectorUrl === null) {
        try {
            $connectorUrl = route(config('jodit.route.name', 'jodit.connector'));
        } catch (\InvalidArgumentException) {
            $connectorUrl = null;
        }
    }
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        wire:ignore
        wire:key="{{ $getLivewireKey() }}"
        x-load
        x-load-src="{{ \Filament\Support\Facades\FilamentAsset::getAlpineComponentSrc('jodit-editor', package: 'nasirkhan/laravel-jodit') }}"
        x-data="joditEditor({
            state: $wire.{{ $applyStateBindingModifiers("\$entangle('{$statePath}')", isOptimisticallyLive: false) }},
            cdnCss: @js(config('jodit.cdn_css')),
            cdnJs: @js(config('jodit.cdn_js')),
            languageScripts: @js($languageScripts),
            pluginScripts: @js($pluginScripts),
            defaults: @js(config('jodit.defaults')),
            height: @js($height),
            fileBrowser: @js($hasFileBrowser),
            connectorUrl: @js($connectorUrl),
            buttons: @js($field->getButtons()),
            debounce: @js($field->getDebounce()),
            disabledPlugins: @js($field->getDisabledPlugins()),
            readOnly: @js($field->isReadOnly()),
            disabled: @js($field->isDisabled()),
            language: @js($language),
            disk: @js($field->getDisk()),
            directory: @js($field->getDirectory()),
            maxFileSize: @js(config('jodit.max_file_size', 10240)),
        })"
    >
        <textarea
            x-ref="editor"
            id="{{ $getId() }}-jodit-editor"
            name="{{ $statePath }}"
            style="min-height: {{ $height }}px; width: 100%"
            @if ($field->getPlaceholder()) placeholder="{{ $field->getPlaceholder() }}" @endif
            @if ($field->isRequired()) required @endif
            @if ($field->isReadOnly()) readonly @endif
            @if ($field->isDisabled()) disabled @endif
        >{{ $getState() ?? '' }}</textarea>
    </div>
</x-dynamic-component>
