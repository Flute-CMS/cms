<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;
use DateTimeImmutable;
use Flute\Core\Modules\Notifications\NotificationChannels;

#[Entity]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
#[Behavior\UpdatedAt(field: 'updatedAt', column: 'updated_at')]
#[Index(columns: ['key'], unique: true)]
#[Index(columns: ['module'])]
#[Index(columns: ['is_enabled'])]
class NotificationTemplate extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string', nullable: false)]
    public string $key;

    /**
     * Module that registered this template (null = core)
     */
    #[Column(type: 'string', nullable: true)]
    public ?string $module = null;

    #[Column(type: 'text', nullable: false)]
    public string $title;

    #[Column(type: 'text', nullable: false)]
    public string $content;

    #[Column(type: 'string', nullable: true)]
    public ?string $icon = null;

    #[Column(type: 'string', default: 'standard')]
    public string $layout = 'standard';

    /**
     * Variables available for substitution, as ['name' => 'description'].
     * @var array<string, mixed>|null Decoded transparently by the JSON typecast.
     */
    #[Column(type: 'text', nullable: true, typecast: 'json')]
    public ?array $variables = null;

    /**
     * Rich components (buttons, progress bars) as a list of definitions.
     * @var array<int|string, mixed>|null Decoded transparently by the JSON typecast.
     */
    #[Column(type: 'text', nullable: true, typecast: 'json')]
    public ?array $components = null;

    /**
     * Delivery channels: ['inapp', 'email', 'telegram', 'push']
     *
     * @var array<int|string, mixed>|null Decoded transparently by the JSON typecast.
     */
    #[Column(type: 'text', nullable: true, typecast: 'json')]
    public ?array $channels = null;

    #[Column(type: 'boolean', default: true)]
    public bool $is_enabled = true;

    #[Column(type: 'boolean', default: false)]
    public bool $is_customized = false;

    /**
     * Original template data from module (for reset functionality)
     *
     * @var array<string, mixed>|null Decoded transparently by the JSON typecast.
     */
    #[Column(type: 'text', nullable: true, typecast: 'json')]
    public ?array $original_data = null;

    /**
     * Template priority for ordering (lower = higher priority)
     */
    #[Column(type: 'integer', default: 100)]
    public int $priority = 100;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $updatedAt = null;

    /**
     * Name => description, or a plain list of names.
     *
     * @return array<int|string, mixed>
     */
    public function getVariables(): array
    {
        return $this->variables ?? [];
    }

    /**
     * @param array<string, mixed>|null $data
     */
    public function setVariables(?array $data): void
    {
        $this->variables = $data ?: null;
    }

    /**
     * @return array<int|string, mixed>
     */
    public function getComponents(): array
    {
        return $this->components ?? [];
    }

    /**
     * @param array<int|string, mixed>|null $data
     */
    public function setComponents(?array $data): void
    {
        $this->components = $data ?: null;
    }

    /**
     * The stored channels plus a module's channel that joins this template by default: NotificationChannels::of().
     *
     * @return list<string>
     */
    public function getChannels(): array
    {
        try {
            return app(NotificationChannels::class)->of($this);
        } catch (\Throwable) {
            // No container (a migration, a bare script): the stored channels only.
            return $this->storedChannels();
        }
    }

    /**
     * @return list<string> the channels the admin (or the template's defaults) saved, without any a module adds
     */
    public function storedChannels(): array
    {
        return $this->normalizeChannels($this->channels ?? []);
    }

    /**
     * @param array<int|string, mixed>|null $data
     */
    public function setChannels(?array $data): void
    {
        $channels = $this->normalizeChannels($data ?? []);

        $this->channels = $channels ?: null;
    }

    /**
     * @return array<string, mixed>
     */
    public function getOriginalData(): array
    {
        return $this->original_data ?? [];
    }

    /**
     * @param array<string, mixed>|null $data
     */
    public function setOriginalData(?array $data): void
    {
        $this->original_data = $data ?: null;
    }

    /** @param string|null $locale recipient language; null = the current request's */
    public function getParsedTitle(array $data = [], ?string $locale = null): string
    {
        return $this->parseTemplate($this->title, $data, $locale);
    }

    public function getParsedContent(array $data = [], ?string $locale = null): string
    {
        return $this->parseTemplate($this->content, $data, $locale);
    }

    public function getParsedComponents(array $data = [], ?string $locale = null): array
    {
        $components = $this->getComponents();
        if (empty($components)) {
            return [];
        }

        return $this->parseComponentsRecursive($components, $data, $locale);
    }

    public function hasChannel(string $channel): bool
    {
        $channels = $this->getChannels();
        if (empty($channels)) {
            return $channel === 'inapp';
        }

        return in_array($channel, $channels, true);
    }

    public function resetToDefaults(): void
    {
        $original = $this->getOriginalData();
        if (empty($original)) {
            return;
        }

        if (isset($original['title']) && is_string($original['title'])) {
            $this->title = $original['title'];
        }

        if (isset($original['content']) && is_string($original['content'])) {
            $this->content = $original['content'];
        }

        if (array_key_exists('icon', $original)) {
            $this->icon = is_string($original['icon']) ? $original['icon'] : null;
        }

        $this->layout = isset($original['layout']) && is_string($original['layout']) ? $original['layout'] : 'standard';
        $this->setComponents(
            isset($original['components']) && is_array($original['components']) ? $original['components'] : null,
        );
        $this->setChannels(
            isset($original['channels']) && is_array($original['channels']) ? $original['channels'] : null,
        );
        $this->is_customized = false;
    }

    protected function parseTemplate(string $template, array $data, ?string $locale = null): string
    {
        // A translation key, a {"en":…,"ru":…} map written in the admin, or plain text.
        if (function_exists('transValue')) {
            $template = transValue($template, $locale);
        }

        $parsed = preg_replace_callback(
            '/\{(\w+)\}|:([a-z_]+)/u',
            static function ($matches) use ($data) {
                $key = $matches[2] ?? $matches[1];
                if (!array_key_exists($key, $data)) {
                    return $matches[0];
                }

                return (string) $data[$key];
            },
            $template,
        );

        return is_string($parsed) ? $parsed : $template;
    }

    protected function parseComponentsRecursive(array $components, array $data, ?string $locale = null): array
    {
        $result = [];

        foreach ($components as $key => $value) {
            if (is_array($value)) {
                $result[$key] = $this->parseComponentsRecursive($value, $data, $locale);
            } elseif (is_string($value)) {
                $translated = $value;
                if (function_exists('__') && !str_contains($value, ' ') && str_contains($value, '.')) {
                    $t = __($value, [], $locale);
                    if ($t !== $value) {
                        $translated = $t;
                    }
                }
                $result[$key] = $this->parseTemplate($translated, $data, $locale);
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /**
     * @param array<int|string, mixed> $channels
     * @return list<string>
     */
    private function normalizeChannels(array $channels): array
    {
        $normalized = [];
        foreach ($channels as $channel) {
            if (!is_string($channel) || $channel === '') {
                continue;
            }

            $normalized[$channel] = true;
        }

        return array_keys($normalized);
    }
}
