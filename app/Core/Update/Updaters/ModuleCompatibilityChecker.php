<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Updaters;

use Composer\Semver\Semver;
use Flute\Core\ModulesManager\ModuleManager;
use ReflectionMethod;
use Throwable;
use UnexpectedValueException;

/**
 * Pure compatibility checks for a module update (PHP, Flute and module-dependency constraints).
 */
class ModuleCompatibilityChecker
{
    public function checkPhpVersion(string $requiredVersion): bool
    {
        return $this->satisfiesVersionConstraint(PHP_VERSION, $requiredVersion);
    }

    public function checkFluteVersion(string $requiredVersion): bool
    {
        $fluteVersion = \Flute\Core\App::VERSION;

        return $this->satisfiesVersionConstraint($fluteVersion, $requiredVersion);
    }

    public function checkModuleDependencies(array $requiredModules): array
    {
        /** @var ModuleManager $moduleManager */
        $moduleManager = app(ModuleManager::class);
        $missingModules = [];

        foreach ($requiredModules as $moduleKey => $moduleVersion) {
            if (!$moduleManager->issetModule($moduleKey)) {
                $missingModules[] = $moduleKey;

                continue;
            }

            $moduleInfo = $moduleManager->getModule($moduleKey);

            if ($moduleInfo->status !== ModuleManager::ACTIVE) {
                $missingModules[] = $moduleKey;

                continue;
            }

            if (
                !empty($moduleVersion)
                && !$this->satisfiesVersionConstraint($moduleInfo->version ?? '1.0.0', (string) $moduleVersion)
            ) {
                $missingModules[] = "{$moduleKey} (требуется версия {$moduleVersion})";
            }
        }

        return $missingModules;
    }

    public function satisfiesVersionConstraint(string $version, string $constraint): bool
    {
        $constraint = trim(html_entity_decode($constraint, ENT_QUOTES | ENT_HTML5));
        if ($constraint === '') {
            return true;
        }

        try {
            $method = new ReflectionMethod(Semver::class, 'satisfies');

            return $method->invoke(null, $version, $this->normalizeVersionConstraint($constraint)) === true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * A module.json "flute" constraint that is missing, unparsable or still allows a 1.x release marks a module
     * written for Flute 1.x.
     */
    public function targetsFlute1(mixed $constraint): bool
    {
        if (!is_scalar($constraint)) {
            return true;
        }

        $constraint = trim(html_entity_decode((string) $constraint, ENT_QUOTES | ENT_HTML5));
        if ($constraint === '') {
            return true;
        }

        try {
            return Semver::satisfies('1.99.99', $this->normalizeVersionConstraint($constraint));
        } catch (UnexpectedValueException) {
            return true;
        }
    }

    public function normalizeVersionConstraint(string $constraint): string
    {
        if (preg_match('/^v?\d+(?:\.\d+){0,3}(?:[-+][0-9A-Za-z.-]+)?$/', $constraint) === 1) {
            return '>=' . $constraint;
        }

        return $constraint;
    }
}
