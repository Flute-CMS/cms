<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Form;

use Flute\Core\Localization\LocaleText;

/**
 * A language without text shows the default-language text as its placeholder.
 */
final class LocalePanes
{
    /**
     * @return list<array{locale: ?string, name: string, id: string, value: string, placeholder: ?string, hidden: bool}>
     */
    public static function for(string $name, mixed $value, bool $translatable, ?string $placeholder): array
    {
        $id = 'field-' . $name;

        if (!$translatable) {
            return [self::pane(null, $name, $id, self::scalar($value), $placeholder, false)];
        }

        $map = LocaleText::toMap($value);
        $default = LocaleText::defaultLocale();

        if (!LocaleText::isMultilingual()) {
            return [self::pane(
                null,
                $name,
                $id,
                $map[$default] ?? LocaleText::pick($map, $default),
                $placeholder,
                false,
            )];
        }

        $hint = self::hint($map[$default] ?? '');
        $ui = LocaleText::currentLocale();
        $panes = [];

        foreach (LocaleText::locales() as $locale) {
            $panes[] = self::pane(
                $locale,
                $name . '[' . $locale . ']',
                $locale === $default ? $id : $id . '-' . $locale,
                $map[$locale] ?? '',
                match (true) {
                    $locale === $default => $placeholder,
                    $hint !== '' => $hint,
                    // The example is written in the admin's language: no Russian sample in the English pane.
                    $locale === $ui => $placeholder,
                    default => null,
                },
                $locale !== $default,
            );
        }

        return $panes;
    }

    /** @return array{locale: ?string, name: string, id: string, value: string, placeholder: ?string, hidden: bool} */
    private static function pane(
        ?string $locale,
        string $name,
        string $id,
        string $value,
        ?string $placeholder,
        bool $hidden,
    ): array {
        return compact('locale', 'name', 'id', 'value', 'placeholder', 'hidden');
    }

    private static function scalar(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private static function hint(string $text): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags($text)));

        return mb_strlen($text) > 140 ? mb_substr($text, 0, 139) . '…' : $text;
    }
}
