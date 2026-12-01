<?php

declare(strict_types = 1);

namespace Flute\Tests\PHPStan\Rules;

use Flute\Core\Router\Contracts\RouterInterface;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;

/**
 * Routes use #[Route]; only admin routes.php may call the router at file level.
 *
 * @implements Rule<Node\Expr\CallLike>
 */
final class RoutesOnlyViaAttributesRule implements Rule
{
    public function getNodeType(): string
    {
        return Node\Expr\CallLike::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if ($scope->isInClass() || $scope->getFunction() !== null || basename($scope->getFile()) === 'routes.php') {
            return [];
        }

        if (!$this->isRouterCall($node, $scope)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(
                'Routes are declared with #[Route] only; a file-level router call is allowed only in an admin routes.php.',
            )
                ->identifier('flute.routeFile')
                ->build(),
        ];
    }

    private function isRouterCall(Node $node, Scope $scope): bool
    {
        $router = new ObjectType(RouterInterface::class);

        if ($node instanceof Node\Expr\MethodCall || $node instanceof Node\Expr\NullsafeMethodCall) {
            return $router->isSuperTypeOf($scope->getType($node->var))->yes();
        }

        if ($node instanceof Node\Expr\StaticCall && $node->class instanceof Node\Name) {
            return $router->isSuperTypeOf(new ObjectType($scope->resolveName($node->class)))->yes();
        }

        return false;
    }
}
