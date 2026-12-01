<?php

declare(strict_types = 1);

namespace Flute\Tests\PHPStan\Rules;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Root `config/*.php` holds literal product settings; only infrastructure files may read the
 * environment (`getenv()`, `env()`, `$_ENV`, `$_SERVER`). Package configs elsewhere are not covered.
 *
 * @implements Rule<Node\Expr>
 */
final class ConfigEnvOnlyForInfrastructureRule implements Rule
{
    private const INFRASTRUCTURE = ['cache.php', 'database.php'];

    private string $configDir;

    public function __construct(string $configDir)
    {
        $this->configDir = rtrim(str_replace('\\', '/', realpath($configDir) ?: $configDir), '/');
    }

    public function getNodeType(): string
    {
        return Node\Expr::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $file = str_replace('\\', '/', $scope->getFile());

        if (dirname($file) !== $this->configDir || in_array(basename($file), self::INFRASTRUCTURE, true)) {
            return [];
        }

        $isEnvRead =
            $node instanceof Node\Expr\FuncCall
            && $node->name instanceof Node\Name
            && in_array(strtolower($node->name->toString()), ['getenv', 'env'], true)
            || $node instanceof Node\Expr\Variable && in_array($node->name, ['_ENV', '_SERVER'], true);

        if (!$isEnvRead) {
            return [];
        }

        return [
            RuleErrorBuilder::message(sprintf(
                'config/%s must hold literal values; env is read only for infrastructure keys (%s).',
                basename($file),
                implode(', ', self::INFRASTRUCTURE),
            ))
                ->identifier('flute.configEnv')
                ->build(),
        ];
    }
}
