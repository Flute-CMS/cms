<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Services\Panels;

/**
 * A hosting panel that does the server chores for the wizard; `$site` is an id from sites().
 */
interface PanelClient
{
    /** @return list<string> what this panel does for a site: `db`, `cron`, `ext` */
    public static function can(): array;

    /**
     * The sites the login can see, for the owner to say which one this is.
     *
     * @return list<array{id: string, name: string, path: string}> `path` — the site's folder on the server
     * @throws PanelRefused
     */
    public function sites(): array;

    /**
     * Creates a database and its user.
     *
     * @return array{database: string, username: string, host: string, port: string}
     * @throws PanelRefused `exists` when the name is taken
     */
    public function database(string $site, string $name, string $password): array;

    /**
     * Adds an every-minute job.
     *
     * @return bool false — a job with this command is already there
     * @throws PanelRefused
     */
    public function cron(string $site, string $command): bool;

    /**
     * Switches PHP extensions on for the site's PHP version.
     *
     * @param list<string> $names
     * @return list<string> the ones the panel could not switch on
     * @throws PanelRefused
     */
    public function extensions(array $names): array;
}
