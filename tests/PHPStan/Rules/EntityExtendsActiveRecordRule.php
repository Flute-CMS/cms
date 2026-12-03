<?php

declare(strict_types = 1);

namespace Flute\Tests\PHPStan\Rules;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @implements Rule<InClassNode>
 */
final class EntityExtendsActiveRecordRule implements Rule
{
    private const ENTITY = 'Cycle\\Annotated\\Annotation\\Entity';
    private const ACTIVE_RECORD = 'Cycle\\ActiveRecord\\ActiveRecord';

    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $class = $node->getClassReflection();
        $isEntity = false;

        foreach ($node->getOriginalNode()->attrGroups as $group) {
            foreach ($group->attrs as $attr) {
                $isEntity = $isEntity || ltrim($attr->name->toString(), '\\') === self::ENTITY;
            }
        }

        if (!$isEntity || $class->isSubclassOf(self::ACTIVE_RECORD)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(sprintf('Entity %s must extend %s.', $class->getName(), self::ACTIVE_RECORD))
                ->identifier('flute.entityActiveRecord')
                ->build(),
        ];
    }
}
