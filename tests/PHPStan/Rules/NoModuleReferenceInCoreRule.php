<?php

declare(strict_types = 1);

namespace Flute\Tests\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * No `Flute\Modules\*` name (use, new, static call, instanceof, type, attribute, ::class) or class-string of one under app/Core.
 * Comments and docblocks are not nodes, so prose stays allowed.
 *
 * @implements Rule<FileNode>
 */
final class NoModuleReferenceInCoreRule implements Rule
{
    private const PREFIX = 'Flute\\Modules\\';

    public function getNodeType(): string
    {
        return FileNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!str_contains(str_replace('\\', '/', $scope->getFile()), '/app/Core/')) {
            return [];
        }

        $hits = ( new NodeFinder() )->find($node->getNodes(), static function (Node $n): bool {
            if ($n instanceof Node\Name) {
                return str_starts_with(ltrim($n->toString(), '\\'), self::PREFIX);
            }

            // Only a whole class-string counts; prose that mentions the namespace is fine.
            return (
                $n instanceof Node\Scalar\String_
                && preg_match('/^\\\\?Flute\\\\Modules\\\\[A-Za-z0-9_\\\\]+$/', $n->value) === 1
            );
        });

        $errors = [];
        $seen = [];

        foreach ($hits as $hit) {
            $name = match (true) {
                $hit instanceof Node\Name => $hit->toString(),
                $hit instanceof Node\Scalar\String_ => $hit->value,
                default => '',
            };
            $key = $hit->getStartLine() . $name;

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $errors[] = RuleErrorBuilder::message(sprintf('Core must not reference module class %s — add a seam (event, registry, contract) instead.', ltrim(
                $name,
                '\\',
            )))
                ->identifier('flute.coreReferencesModule')
                ->line($hit->getStartLine())
                ->build();
        }

        return $errors;
    }
}
