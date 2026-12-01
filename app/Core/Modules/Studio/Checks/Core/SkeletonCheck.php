<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Checks\Core;

use Flute\Core\Modules\Studio\Checks\CheckContext;
use Flute\Core\Modules\Studio\Checks\CheckIssue;
use Flute\Core\Modules\Studio\Checks\PublishCheck;
use Flute\Core\Modules\Studio\Components\ComponentMarkup;
use Flute\Core\Modules\Studio\Frame\FrameSchema;
use Flute\Core\Modules\Studio\Skeleton\SkeletonContract;
use Flute\Core\Modules\Studio\Skeleton\SkeletonLint;
use Flute\Core\Modules\Studio\Skeleton\SkeletonStore;

/**
 * The draft site template of the active theme against the rules that theme declares (`skeleton.checks`):
 * what renders fine but leaves visitors without a way around the site. A part the theme appends by
 * itself counts as placed; a rule the theme does not declare is not checked.
 */
final class SkeletonCheck implements PublishCheck
{
    private const PREFIX = 'studio.checks.skeleton.';

    /** @param \Closure(string): mixed $frame a draft frame value by key */
    public function __construct(
        private readonly SkeletonStore $store,
        private readonly FrameSchema $schema,
        private readonly SkeletonLint $lint,
        private readonly \Closure $frame,
    ) {
    }

    public function key(): string
    {
        return 'skeleton';
    }

    public function run(CheckContext $context): array
    {
        $spec = $this->schema->skeleton();
        $entry = $this->store->draft();

        if ($spec === null || $entry === null) {
            return [];
        }

        $clean = ComponentMarkup::clean($entry['template'], $spec->attributes());
        $placed = SkeletonContract::placed($clean);
        $present = [...$placed, ...SkeletonContract::kept($placed, $spec, $clean)];
        $found = [];

        foreach ($spec->checks as $code => $rule) {
            foreach ($rule['when'] as $key => $value) {
                if (( $this->frame )($key) !== $value) {
                    continue 2;
                }
            }

            if (
                array_filter($rule['any'], static fn(string $name): bool => self::has($name, $present, $clean)) === []
            ) {
                $found[] = $code;
            }
        }

        if (in_array('no_media', array_column($this->lint->run($entry['template'], $entry['css']), 'code'), true)) {
            $found[] = 'no_media';
        }

        return array_map(
            static fn(string $code): CheckIssue => new CheckIssue(CheckIssue::WARNING, self::PREFIX . $code),
            $found,
        );
    }

    /**
     * A region sigil (`zone:<key>:center`) is its zone too; `#id` is an element the template writes itself.
     *
     * @param list<string> $present
     */
    private static function has(string $name, array $present, string $clean): bool
    {
        if (str_starts_with($name, '#')) {
            return preg_match('/\sid="' . preg_quote(substr($name, 1), '/') . '"/', $clean) === 1;
        }

        foreach ($present as $part) {
            if ($part === $name || str_starts_with($part, $name . ':')) {
                return true;
            }
        }

        return false;
    }
}
