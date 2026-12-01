<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager\Concerns;

use Closure;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleLicence;
use Flute\Core\ModulesManager\ModuleManager;
use Illuminate\Support\Collection;

/**
 * An active module the installation holds no licence for, and every active module requiring it, reads as
 * disabled for this process without its row being touched: it boots again on its own once the licence returns.
 */
trait WithholdsUnlicensedModules
{
    /** @var list<string> */
    protected array $withheld = [];

    /** @var list<string> encoded modules among {@see $withheld}: their code is kept from loading */
    protected array $gated = [];

    protected ?Closure $autoloadGate = null;

    /** @return Collection<string, ModuleInformation> */
    public function getWithheld(): Collection
    {
        $this->initialize();

        return $this->modules->filter(static fn(ModuleInformation $module): bool => $module->licenceWithheld);
    }

    /**
     * A resident worker decided at boot. When the licences say otherwise now (a grant refreshed after
     * a response, one that aged out), every worker is restarted to decide again.
     */
    public function recheckLicences(): void
    {
        if (!$this->initialized) {
            return;
        }

        $candidates = $this->modules->filter(
            static fn(ModuleInformation $module): bool => (
                $module->licenceWithheld
                || $module->status === ModuleManager::ACTIVE
            ),
        );
        $licence = app(ModuleLicence::class);
        $withheld = self::dependents($licence->withheld($candidates->keys()->all()), $candidates);
        if ($withheld === $this->withheld) {
            return;
        }

        $licence->remember($withheld);
        ModuleLicence::announce();
    }

    protected function withholdUnlicensedModules(): void
    {
        foreach ($this->modules as $module) {
            $module->licenceWithheld = false;
        }

        $licence = app(ModuleLicence::class);
        $this->gated = $licence->withheld($this->activeModules->keys()->all());
        $this->withheld = self::dependents($this->gated, $this->activeModules);

        foreach ($this->withheld as $key) {
            $module = $this->modules->get($key);
            $module->status = ModuleManager::DISABLED;
            $module->licenceWithheld = true;
        }

        if ($this->withheld !== []) {
            $this->setActiveModules();
            $this->setDisabledModules();
        }

        if ($this->gated !== [] && $this->autoloadGate === null) {
            $this->autoloadGate = ModuleLicence::gate(app()->getLoader(), fn(): array => $this->gated);
        }

        $licence->remember($this->withheld);
    }

    /**
     * @param list<string> $gated
     * @param Collection<string, ModuleInformation> $active
     * @return list<string> $gated and every module of $active that requires one of them, directly or not
     */
    private static function dependents(array $gated, Collection $active): array
    {
        $withheld = array_fill_keys($gated, true);

        do {
            $grown = false;
            foreach ($active as $key => $module) {
                if (isset($withheld[$key])) {
                    continue;
                }
                foreach (array_keys((array) ( $module->dependencies['modules'] ?? [] )) as $dependency) {
                    if (isset($withheld[$dependency])) {
                        $withheld[$key] = true;
                        $grown = true;

                        break;
                    }
                }
            }
        } while ($grown);

        $keys = array_map(strval(...), array_keys($withheld));
        sort($keys);

        return $keys;
    }
}
