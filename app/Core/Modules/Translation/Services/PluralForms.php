<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Translation\Services;

use Symfony\Component\Translation\Exception\InvalidArgumentException;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Translation\Translator;

/** How a message with a `count` picks its word form. */
final class PluralForms
{
    /** Codes the engine gives another language than Symfony does: `br` is Brazilian Portuguese here, Breton there. */
    private const RULE_LOCALES = [
        'br' => 'pt_BR',
        'tl' => 'fil',
        // Symfony gives these a single form, and a text with "one|many" would never reach its second one.
        'az' => 'en',
        'id' => 'en',
        'ka' => 'en',
        'kk' => 'en',
        'ko' => 'en',
        'ky' => 'en',
        'ms' => 'en',
        'tg' => 'en',
        'th' => 'en',
        'tr' => 'en',
        'vi' => 'en',
    ];

    /**
     * Pluralises only messages that have forms (`|`); every other message gets `%count%` as a plain placeholder, since Symfony strips a leading `word:` ("members: :count" rendered as ":count").
     *
     * @param array<string, mixed> $params
     */
    public static function render(
        Translator $translator,
        string $id,
        array $params,
        ?string $domain,
        string $locale,
    ): string {
        if (!array_key_exists('%count%', $params)) {
            return $translator->trans($id, $params, $domain, $locale);
        }

        $template = $translator->getCatalogue($locale)->get($id, $domain ?? 'messages');
        if (str_contains($template, '|')) {
            try {
                return isset(self::RULE_LOCALES[$locale])
                    ? ( new IdentityTranslator() )->trans($template, $params, null, self::RULE_LOCALES[$locale])
                    : $translator->trans($id, $params, $domain, $locale);
            } catch (InvalidArgumentException) {
                $count = is_numeric($params['%count%']) ? (float) $params['%count%'] : 0.0;

                return strtr(self::oneOrRest($template, $count), array_map(strval(...), $params));
            }
        }

        $count = $params['%count%'];
        unset($params['%count%']);

        return strtr($translator->trans($id, $params, $domain, $locale), ['%count%' => (string) $count]);
    }

    /**
     * A message with fewer forms than the locale's plural rule needs (two forms in
     * Russian) is read as "one | everything else" instead of failing the page.
     */
    public static function oneOrRest(string $message, int|float $count): string
    {
        if (!str_contains($message, '|')) {
            return $message;
        }

        $forms = explode('|', $message);

        return $count == 1 ? $forms[0] : ( end($forms) ?: $message );
    }
}
