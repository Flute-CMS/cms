<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Services;

use Flute\Core\Services\ConfigurationService;

class InstallerConfig
{
    /**
     * @var ConfigurationService
     */
    protected $configService;

    public function __construct(ConfigurationService $configService)
    {
        $this->configService = $configService;
    }

    /** The wizard's state as saved on disk: another worker or request may have moved it since this one loaded. */
    public function refresh(): void
    {
        $this->configService->refresh('installer');
    }

    public function isInstalled(): bool
    {
        return filter_var($this->configService->get('installer.finished', false), FILTER_VALIDATE_BOOLEAN);
    }

    /** @return list<string> install stages that already ran, in the order they ran */
    public function done(): array
    {
        $done = $this->configService->get('installer.params.done', []);

        return is_array($done) ? array_values(array_filter($done, 'is_string')) : [];
    }

    public function markDone(string $stage): void
    {
        $done = $this->done();

        if (!in_array($stage, $done, true)) {
            $done[] = $stage;
            $this->setParam('done', $done);
        }
    }

    public function markAsInstalled(): void
    {
        $config = $this->configService->get('installer', []);
        if (!is_array($config)) {
            $config = [];
        }

        $config['finished'] = true;

        $this->configService->set('installer', $config);
        $this->configService->save();
        if (@file_put_contents(storage_path('.installed'), (string) time()) === false) {
            logs('installer')->error(
                'storage/.installed was not written: the wizard is guarded by config/installer.php alone.',
            );
        }
    }

    /** Installed before, but `config/` was overwritten (an archive unpacked over the site): the wizard is not for visitors. */
    public function isLocked(): bool
    {
        return !$this->isInstalled() && is_file(storage_path('.installed'));
    }

    public function getParams(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            $params = $this->configService->get('installer.params', []);

            return is_array($params) ? $params : [];
        }

        return $this->configService->get("installer.params.{$key}", $default);
    }

    public function setParam(string $key, mixed $value): void
    {
        $this->configService->set("installer.params.{$key}", $value);
        $this->configService->save();
    }

    public function setParams(array $params): void
    {
        foreach ($params as $key => $value) {
            $this->configService->set("installer.params.{$key}", $value);
        }

        $this->configService->save();
    }
}
