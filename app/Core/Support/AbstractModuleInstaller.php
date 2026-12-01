<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleMenu;

abstract class AbstractModuleInstaller
{
    protected ?string $key = null;

    public function __construct(?string $key = null)
    {
        $this->key = $key;
    }

    public function getKey(): ?string
    {
        return $this->key;
    }

    /**
     * Legacy: declare "menu" in module.json instead ({@see ModuleMenu}).
     */
    public function getNavItem(): ?NavbarItem
    {
        return null;
    }

    /**
     * Multilingual text as a JSON map for a stored field. Use it, not `__()`: module translations are not loaded on install.
     */
    protected function texts(string $key): string
    {
        return ModuleMenu::texts((string) $this->key, $key);
    }

    abstract public function install(ModuleInformation &$module): bool;

    /**
     * Also called when an install fails after `install()` ran — undo what it wrote outside the
     * module's tables; must be safe to run on a half-installed module.
     */
    abstract public function uninstall(ModuleInformation &$module): bool;

    /**
     * Called after a successful install: nothing can roll back past this, so settings writes belong here.
     */
    public function installed(ModuleInformation $module): void
    {
    }

    protected function importMigrations(): void
    {
        $directory = sprintf('app/Modules/%s/database/migrations', $this->getKey());

        app(DatabaseConnection::class)->runMigrations($directory);
    }
}
