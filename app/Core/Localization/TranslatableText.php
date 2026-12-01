<?php

declare(strict_types = 1);

namespace Flute\Core\Localization;

/** One translatable text of a {@see Contracts\TranslatableSource}. */
final readonly class TranslatableText
{
    /**
     * @param string      $id      unique within its source
     * @param string      $label   what the admin recognises it by: the item's name ("Servers")
     * @param mixed       $value   stored value: plain string, JSON locale map or array
     * @param string      $format  text | html | markdown
     * @param string|null $url     where the text is edited
     * @param string|null $detail  which text of the item, shown under the label ("Title")
     * @param string|null $group   section heading on the Translations screen; the source label when null
     * @param string|null $surface admin surface that edits the item (`navigation.form`), opened with $record
     * @param string|null $record  record id passed to $surface; texts of one record are shown together
     */
    public function __construct(
        public string $id,
        public string $label,
        public mixed $value,
        public string $format = 'text',
        public ?string $url = null,
        public ?string $detail = null,
        public ?string $group = null,
        public ?string $surface = null,
        public ?string $record = null,
    ) {
    }

    /** @return array<string, string> */
    public function map(): array
    {
        return LocaleText::toMap($this->value);
    }
}
