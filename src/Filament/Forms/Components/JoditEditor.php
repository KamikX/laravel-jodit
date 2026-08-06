<?php

namespace KamikX\LaravelJodit\Filament\Forms\Components;

use Closure;
use Filament\Forms\Components\Concerns\CanBeReadOnly;
use Filament\Forms\Components\Concerns\HasPlaceholder;
use Filament\Forms\Components\Field;
use KamikX\LaravelJodit\Support\JoditConfiguration;
use LogicException;

if (! class_exists(Field::class)) {
    throw new LogicException(
        'The Filament Jodit editor requires filament/forms. Install it with: composer require filament/forms:^5.0',
    );
}

class JoditEditor extends Field
{
    use CanBeReadOnly;
    use HasPlaceholder;

    protected string $view = 'jodit::filament.forms.components.jodit-editor';

    protected string|array|Closure|null $buttons = null;

    protected string|Closure|null $basePath = null;

    /**
     * @var array<int, string | array | Closure | null>
     */
    protected array $extraButtons = [];

    protected string|Closure|null $connectorUrl = null;

    protected int|string|Closure|null $editorDebounce = 300;

    protected string|Closure|null $directory = null;

    protected string|Closure|null $disk = null;

    protected string|array|Closure|null $disabledPlugins = null;

    protected bool|Closure $fileBrowser = true;

    protected int|string|Closure $height = 0;

    protected string|Closure|null $language = null;

    protected string|Closure|null $profile = null;

    protected string|Closure|null $preset = null;

    protected array|Closure $configuration = [];

    public function buttons(string|array|Closure|null $buttons): static
    {
        $this->buttons = $buttons;

        return $this;
    }

    public function basePath(string|Closure|null $basePath): static
    {
        $this->basePath = $basePath;

        return $this;
    }

    public function getBasePath(): ?string
    {
        return $this->evaluate($this->basePath);
    }

    public function extraButtons(string|array|Closure|null $buttons): static
    {
        if ($buttons !== null) {
            $this->extraButtons[] = $buttons;
        }

        return $this;
    }

    /**
     * @return array<int, string> | string
     */
    public function getButtons(): array|string
    {
        $buttons = $this->evaluate($this->buttons);
        $extraButtons = [];

        foreach ($this->extraButtons as $buttonsToAppend) {
            $resolvedButtons = $this->evaluate($buttonsToAppend);

            if ($resolvedButtons === null) {
                continue;
            }

            $extraButtons = array_merge(
                $extraButtons,
                $this->parseButtons($resolvedButtons),
            );
        }

        if ($extraButtons === []) {
            return $buttons ?? $this->resolveBaseButtons(null);
        }

        return array_merge(
            $this->resolveBaseButtons($buttons),
            $extraButtons,
        );
    }

    /**
     * @return array<int, string>
     */
    private function resolveBaseButtons(string|array|null $buttons): array
    {
        if ($buttons !== null) {
            return $this->parseButtons($buttons);
        }

        $profiles = (array) config('jodit.profiles', []);
        $profileName = $this->getProfile() ?? config('jodit.default_profile');

        if ($profileName && isset($profiles[$profileName])) {
            return (array) $profiles[$profileName];
        }

        return (array) ($profiles['full'] ?? []);
    }

    /**
     * @return array<int, string>
     */
    private function parseButtons(string|array $buttons): array
    {
        if (is_array($buttons)) {
            return $buttons;
        }

        $decoded = json_decode($buttons, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        $decoded = json_decode(str_replace("'", '"', $buttons), true);
        if (is_array($decoded)) {
            return $decoded;
        }

        return array_values(array_filter(array_map('trim', explode(',', $buttons))));
    }

    public function connectorUrl(string|Closure|null $connectorUrl): static
    {
        $this->connectorUrl = $connectorUrl;

        return $this;
    }

    public function getConnectorUrl(): ?string
    {
        return $this->evaluate($this->connectorUrl);
    }

    public function debounce(int|string|Closure|null $delay = 500): static
    {
        $this->editorDebounce = $delay;

        if (! $delay instanceof Closure) {
            parent::debounce($delay);
        }

        return $this;
    }

    public function getDebounce(): int
    {
        $debounce = $this->evaluate($this->editorDebounce);

        if (is_numeric($debounce)) {
            return (int) $debounce;
        }

        if (str($debounce)->endsWith('ms')) {
            return (int) (string) str($debounce)->beforeLast('ms');
        }

        if (str($debounce)->endsWith('s')) {
            return ((int) (string) str($debounce)->beforeLast('s')) * 1000;
        }

        return (int) preg_replace('/[^0-9]/', '', (string) $debounce);
    }

    public function directory(string|Closure|null $directory): static
    {
        $this->directory = $directory;

        return $this;
    }

    public function getDirectory(): ?string
    {
        return $this->evaluate($this->directory);
    }

    public function disk(string|Closure|null $disk): static
    {
        $this->disk = $disk;

        return $this;
    }

    public function getDisk(): ?string
    {
        return $this->evaluate($this->disk);
    }

    public function disablePlugins(string|array|Closure|null $plugins): static
    {
        $this->disabledPlugins = $plugins;

        return $this;
    }

    /**
     * @return array<int, string> | string | null
     */
    public function getDisabledPlugins(): array|string|null
    {
        return $this->evaluate($this->disabledPlugins);
    }

    public function fileBrowser(bool|Closure $fileBrowser = true): static
    {
        $this->fileBrowser = $fileBrowser;

        return $this;
    }

    public function hasFileBrowser(): bool
    {
        return (bool) $this->evaluate($this->fileBrowser);
    }

    public function height(int|string|Closure $height): static
    {
        $this->height = $height;

        return $this;
    }

    public function getHeight(): int|string
    {
        return $this->evaluate($this->height);
    }

    public function language(string|Closure|null $language): static
    {
        $this->language = $language;

        return $this;
    }

    public function getLanguage(): ?string
    {
        return $this->evaluate($this->language);
    }

    public function preset(string|Closure|null $preset): static
    {
        $this->preset = $preset;

        return $this;
    }

    public function getPreset(): ?string
    {
        return $this->evaluate($this->preset);
    }

    public function config(array|Closure $config): static
    {
        $this->configuration = $config;

        return $this;
    }

    public function getConfig(): array
    {
        return JoditConfiguration::resolve(
            $this->getPreset(),
            (array) $this->evaluate($this->configuration),
        );
    }

    public function profile(string|Closure|null $profile): static
    {
        $this->profile = $profile;

        return $this;
    }

    public function getProfile(): ?string
    {
        return $this->evaluate($this->profile);
    }
}
