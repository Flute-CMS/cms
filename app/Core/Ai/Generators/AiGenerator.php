<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Generators;

use InvalidArgumentException;

/**
 * "Make it with AI" menu item on a screen; every write its run makes goes through the capability journal.
 */
final class AiGenerator
{
    /**
     * @param string                    $id           dotted slug, unique site-wide
     * @param string                    $screen       the header key it is offered on (`page-header` prop `ai`)
     * @param string                    $label        menu item: translation key or literal
     * @param string                    $prompt       the request put into the composer (translation key or literal)
     * @param string                    $goal         English brief for the model: what to make, how, what to
     *                                                report at the end; `{request}` = the admin's sent text
     * @param list<string>              $capabilities capability ids (`shop_products`) or single methods
     *                                                (`shop_products.create`) the run may use
     * @param string|list<string>|null  $permission   any one of them, on top of `admin.ai`
     */
    public function __construct(
        public readonly string $id,
        public readonly string $screen,
        public readonly string $label,
        public readonly string $prompt,
        public readonly string $goal,
        public readonly array $capabilities,
        public readonly string|array|null $permission = null,
    ) {
        if (preg_match('/^[a-z0-9][a-z0-9_\-]*(\.[a-z0-9_\-]+)*$/', $id) !== 1) {
            throw new InvalidArgumentException("AI generator id '{$id}' must be a dotted lowercase slug.");
        }

        if ($screen === '' || $capabilities === []) {
            throw new InvalidArgumentException("AI generator '{$id}' needs a screen and at least one capability.");
        }
    }
}
