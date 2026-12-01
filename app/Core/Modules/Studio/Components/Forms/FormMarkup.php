<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components\Forms;

/**
 * The form part of the authored-markup allow-list: `<form data-lx-form="name">` with labelled fields and a
 * `<button data-lx-submit>`. The form never names where it posts: the behaviour sends it to the block's own
 * address, and the server reads the field set from the published markup, never from the request.
 */
final class FormMarkup
{
    public const TAGS = ['form', 'label', 'input', 'textarea', 'select', 'option'];

    public const HOOKS = ['data-lx-form', 'data-lx-submit', 'data-lx-form-done', 'data-lx-form-error'];

    public const INPUT_TYPES = ['text', 'email', 'tel', 'url', 'number', 'checkbox'];

    public const MAX_FIELDS = 12;

    public const MAX_VALUE = 2000;

    public const NAME = '/^[a-z][a-z0-9_]{0,31}$/';

    private const FORM_NAME = '/^[a-z][a-z0-9_-]{0,39}$/';

    // A hyphen keeps an id from being a JavaScript identifier, so a field never shadows a global like window.flute.
    private const ID = '/^[a-z][a-z0-9]*(?:-[a-z0-9]+)+$/';

    private const AUTOCOMPLETE = [
        'on',
        'off',
        'name',
        'given-name',
        'family-name',
        'nickname',
        'email',
        'tel',
        'url',
        'organization',
    ];

    private const FIELDS = ['input', 'textarea', 'select'];

    /** Why the element goes (a lint reason), or null when it stays. */
    public static function refusal(\DOMElement $element, string $tag): ?string
    {
        $form = self::formOf($element);

        return match ($tag) {
            'form' => $form === null && preg_match(self::FORM_NAME, $element->getAttribute('data-lx-form')) === 1
                ? null
                : 'tag',
            'label' => null,
            'option' => $form !== null && strtolower($element->parentNode->nodeName ?? '') === 'select' ? null : 'tag',
            default => $form !== null && self::isField($element) && self::rank($form, $element) < self::MAX_FIELDS
                ? null
                : 'tag',
        };
    }

    /** True / false for an attribute this file decides on, null for one it leaves to the general rules. */
    public static function verdict(string $tag, string $name, string $value): ?bool
    {
        if (in_array($name, self::HOOKS, true)) {
            return $name === 'data-lx-form'
                ? $tag === 'form' && preg_match(self::FORM_NAME, $value) === 1
                : $value === '';
        }

        return match (true) {
            $tag === 'form' && $name === 'method' => strtolower($value) === 'post',
            $tag === 'label' && $name === 'for', in_array($tag, self::FIELDS, true) && $name === 'id' => preg_match(
                self::ID,
                $value,
            ) === 1,
            in_array($tag, self::FIELDS, true) && $name === 'name' => preg_match(self::NAME, $value) === 1,
            in_array($tag, self::FIELDS, true) && $name === 'required' => $value === '' || $value === 'required',
            in_array($tag, self::FIELDS, true) && $name === 'autocomplete' => in_array(
                $value,
                self::AUTOCOMPLETE,
                true,
            ),
            $tag === 'input' && $name === 'type' => in_array(strtolower($value), self::INPUT_TYPES, true),
            $tag !== 'select' && in_array($tag, self::FIELDS, true) && $name === 'maxlength' => self::isLength($value),
            $tag !== 'select' && in_array($tag, self::FIELDS, true) && $name === 'placeholder' => mb_strlen($value)
                <= 200,
            $tag === 'textarea' && $name === 'rows' => preg_match('/^(?:[1-9]|1\d|20)$/', $value) === 1,
            ( $tag === 'option' || $tag === 'input' ) && $name === 'value' => mb_strlen($value) <= 200,
            default => null,
        };
    }

    /** What the cleaner writes after the attributes: a kept form posts, its submit button submits. */
    public static function finish(\DOMElement $element, string $tag): void
    {
        if ($tag === 'form') {
            // Without the script a form would GET the page with every value in the address.
            $element->setAttribute('method', 'post');
        }

        if ($tag === 'button') {
            $submits = $element->hasAttribute('data-lx-submit') && self::formOf($element) !== null;
            $element->setAttribute('type', $submits ? 'submit' : 'button');
        }
    }

    public static function isField(\DOMElement $element): bool
    {
        $tag = strtolower($element->tagName);

        if (!in_array($tag, self::FIELDS, true) || preg_match(self::NAME, $element->getAttribute('name')) !== 1) {
            return false;
        }

        $type = strtolower($element->getAttribute('type') ?: 'text');

        return $tag !== 'input' || in_array($type, self::INPUT_TYPES, true);
    }

    private static function formOf(\DOMElement $element): ?\DOMElement
    {
        for ($node = $element->parentNode; $node instanceof \DOMElement; $node = $node->parentNode) {
            if (strtolower($node->tagName) === 'form') {
                return $node;
            }
        }

        return null;
    }

    /** The field's place among the form's fields; the ones past the cap go. */
    private static function rank(\DOMElement $form, \DOMElement $field): int
    {
        $at = 0;

        foreach ($form->getElementsByTagName('*') as $node) {
            if ($node === $field) {
                return $at;
            }

            if ($node instanceof \DOMElement && self::isField($node)) {
                $at++;
            }
        }

        return $at;
    }

    private static function isLength(string $value): bool
    {
        return ctype_digit($value) && (int) $value >= 1 && (int) $value <= self::MAX_VALUE;
    }
}
