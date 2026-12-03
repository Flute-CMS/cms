<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Fields;

/**
 * Typed field in a section settings schema. Only types the catalog needs;
 * not a universal form builder.
 *
 * Modifier meaning depends on type: max() — string length for text, upper
 * bound for number (via range()), row cap for repeater.
 */
final class Field
{
    public const TEXT = 'text';
    public const TEXTAREA = 'textarea';
    public const RICHTEXT = 'richtext';
    public const LINK = 'link';
    public const IMAGE = 'image';
    public const NUMBER = 'number';
    public const SELECT = 'select';
    public const TOGGLE = 'toggle';
    public const COLOR = 'color';
    public const SERVER = 'server';
    public const REPEATER = 'repeater';
    public const ICON = 'icon';
    /** A file kept privately ({@see \Flute\Core\Modules\Sections\Downloads\PrivateFiles}): its 32-hex id. */
    public const FILE = 'file';

    public const REPEATER_DEFAULT_CAP = 20;

    private bool $required = false;
    private ?int $max = null;
    private mixed $default = null;

    /** i18n key of the inspector label; null = the shared `sections.studio.fields.<key>`. */
    private ?string $label = null;

    /** @var array<array-key, string> value => label (i18n key or text) for SELECT */
    private array $options = [];

    private ?int $minValue = null;
    private ?int $maxValue = null;

    /** @var array<Field> subfields for REPEATER */
    private array $subFields = [];

    /** TEXTAREA holding source code: the editor language (`html`, `css`), null = prose. */
    private ?string $code = null;

    /** A text the machine reads (a key, a binding, a variant word): never offered for translation. */
    private bool $literal = false;

    /** REPEATER: i18n key of one row's noun as `Вопрос|вопроса|вопросов` (name, genitive one, genitive many). */
    private ?string $item = null;

    private function __construct(
        private readonly string $key,
        private readonly string $type,
    ) {
    }

    public static function text(string $key): self
    {
        return new self($key, self::TEXT);
    }

    public static function textarea(string $key): self
    {
        return new self($key, self::TEXTAREA);
    }

    public static function richtext(string $key): self
    {
        return new self($key, self::RICHTEXT);
    }

    public static function link(string $key): self
    {
        return new self($key, self::LINK);
    }

    public static function image(string $key): self
    {
        return new self($key, self::IMAGE);
    }

    public static function number(string $key): self
    {
        return new self($key, self::NUMBER);
    }

    public static function select(string $key): self
    {
        return new self($key, self::SELECT);
    }

    public static function toggle(string $key): self
    {
        return new self($key, self::TOGGLE);
    }

    public static function color(string $key): self
    {
        return new self($key, self::COLOR);
    }

    public static function server(string $key): self
    {
        return new self($key, self::SERVER);
    }

    public static function file(string $key): self
    {
        return new self($key, self::FILE);
    }

    public static function repeater(string $key): self
    {
        return new self($key, self::REPEATER);
    }

    /** An icon path from the icon registry (`sl.linear.star`); Studio offers a picker. */
    public static function icon(string $key): self
    {
        return ( new self($key, self::ICON) )->max(80);
    }

    public function required(): self
    {
        $this->required = true;

        return $this;
    }

    /** For strings — max length; for repeater — row cap. */
    public function max(int $max): self
    {
        $this->max = $max;

        return $this;
    }

    /** A TEXTAREA of source code in $language: the editor shows a code editor instead of a text box. */
    public function code(string $language): self
    {
        $this->code = $language;

        return $this;
    }

    public function item(string $translationKey): self
    {
        $this->item = $translationKey;

        return $this;
    }

    public function itemKey(): ?string
    {
        return $this->item;
    }

    public function literal(): self
    {
        $this->literal = true;

        return $this;
    }

    public function isLiteral(): bool
    {
        return $this->literal;
    }

    public function codeLanguage(): ?string
    {
        return $this->code;
    }

    public function range(int $min, int $max): self
    {
        $this->minValue = $min;
        $this->maxValue = $max;

        return $this;
    }

    /** @param array<array-key, string> $options value => label */
    public function options(array $options): self
    {
        $this->options = $options;

        return $this;
    }

    /** @param array<Field> $fields REPEATER row subfields */
    public function fields(array $fields): self
    {
        $this->subFields = $fields;

        return $this;
    }

    public function default(mixed $value): self
    {
        $this->default = $value;

        return $this;
    }

    /** Own label key — a module block names fields in its own i18n domain. */
    public function label(string $translationKey): self
    {
        $this->label = $translationKey;

        return $this;
    }

    public function labelKey(): string
    {
        return $this->label ?? 'sections.studio.fields.' . $this->key;
    }

    public function key(): string
    {
        return $this->key;
    }

    public function type(): string
    {
        return $this->type;
    }

    public function isRequired(): bool
    {
        return $this->required;
    }

    public function maxLength(): ?int
    {
        return $this->max;
    }

    public function minValue(): ?int
    {
        return $this->minValue;
    }

    public function maxValue(): ?int
    {
        return $this->maxValue;
    }

    /** @return array<array-key, string> */
    public function optionsList(): array
    {
        return $this->options;
    }

    /** @return array<Field> */
    public function subFields(): array
    {
        return $this->subFields;
    }

    public function defaultValue(): mixed
    {
        return $this->default;
    }
}
