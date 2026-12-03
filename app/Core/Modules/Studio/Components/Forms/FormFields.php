<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components\Forms;

/**
 * The fields of one form, read from a published block as it renders (after the sanitizer and the fill),
 * so a request can only answer what the page itself asks.
 *
 * @phpstan-type Field array{name: string, type: string, required: bool, max: int, label: string, options: array<string, string>, checked: string}
 *         options = value => the text the visitor picked it by
 * @phpstan-type Form array{title: string, fields: list<Field>}
 */
final class FormFields
{
    private const LABEL_MAX = 80;

    /** @return Form|null null when the markup holds no form of that name */
    public static function of(string $html, string $name): ?array
    {
        if (preg_match('/^[a-z][a-z0-9_-]{0,39}$/', $name) !== 1 || !str_contains($html, 'data-lx-form')) {
            return null;
        }

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML(
            '<?xml encoding="UTF-8"><div>' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $form = null;

        foreach ($dom->getElementsByTagName('form') as $candidate) {
            if ($candidate->getAttribute('data-lx-form') === $name) {
                $form = $candidate;

                break;
            }
        }

        if ($form === null) {
            return null;
        }

        $fields = [];

        foreach ($form->getElementsByTagName('*') as $element) {
            if (!$element instanceof \DOMElement || !FormMarkup::isField($element)) {
                continue;
            }

            $field = self::field($form, $element);
            $fields[$field['name']] ??= $field;
        }

        return [
            'title' => self::title($dom, $form, $name),
            'fields' => array_slice(array_values($fields), 0, FormMarkup::MAX_FIELDS),
        ];
    }

    /** @return Field */
    private static function field(\DOMElement $form, \DOMElement $element): array
    {
        $tag = strtolower($element->tagName);
        $type = match ($tag) {
            'input' => strtolower($element->getAttribute('type') ?: 'text'),
            default => $tag,
        };
        $length = (int) $element->getAttribute('maxlength');
        $options = [];

        if ($tag === 'select') {
            foreach ($element->getElementsByTagName('option') as $option) {
                $label = self::text($option->textContent);
                $options[$option->hasAttribute('value') ? $option->getAttribute('value') : $label] = $label;
            }
        }

        return [
            'name' => $element->getAttribute('name'),
            'type' => $type,
            'required' => $element->hasAttribute('required'),
            'max' => $length >= 1 ? min($length, FormMarkup::MAX_VALUE) : FormMarkup::MAX_VALUE,
            // Without the author's required mark or colon: the message reads «Имя: …».
            'label' => preg_replace('/[\s*:]+$/u', '', self::label($form, $element)) ?: $element->getAttribute('name'),
            'options' => $options,
            'checked' => $type === 'checkbox' ? $element->getAttribute('value') : '',
        ];
    }

    /** What the visitor reads next to the field: its <label>, else its aria-label or placeholder, else its name. */
    private static function label(\DOMElement $form, \DOMElement $element): string
    {
        $id = $element->getAttribute('id');

        if ($id !== '') {
            foreach ($form->getElementsByTagName('label') as $label) {
                if ($label->getAttribute('for') === $id) {
                    return self::text($label->textContent);
                }
            }
        }

        for ($node = $element->parentNode; $node instanceof \DOMElement && $node !== $form; $node = $node->parentNode) {
            if (strtolower($node->tagName) === 'label') {
                // A wrapping label also holds the select's options or a textarea's text.
                $text = str_replace(
                    strtolower($element->tagName) === 'input' ? '' : $element->textContent,
                    '',
                    $node->textContent,
                );

                if (self::text($text) !== '') {
                    return self::text($text);
                }
            }
        }

        foreach (['aria-label', 'placeholder', 'title'] as $attribute) {
            if (self::text($element->getAttribute($attribute)) !== '') {
                return self::text($element->getAttribute($attribute));
            }
        }

        return $element->getAttribute('name');
    }

    private static function title(\DOMDocument $dom, \DOMElement $form, string $name): string
    {
        foreach (['aria-label', 'title'] as $attribute) {
            if (self::text($form->getAttribute($attribute)) !== '') {
                return self::text($form->getAttribute($attribute));
            }
        }

        $xpath = new \DOMXPath($dom);
        $heading = $xpath->query('//h1|//h2|//h3|//h4|//h5|//h6');
        $first = $heading === false ? null : $heading->item(0);

        return $first instanceof \DOMElement && self::text($first->textContent) !== ''
            ? self::text($first->textContent)
            : $name;
    }

    private static function text(string $text): string
    {
        // «Имя *:» reads as «Имя» in the message: the required mark belongs to the form, not to the answer.
        $text = trim((string) preg_replace(['/\s+/u', '/[\s*:]+$/u'], [' ', ''], $text));

        return mb_strimwidth($text, 0, self::LABEL_MAX, '…');
    }
}
