<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Starters;

use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Studio\Content\FreshDraft;
use Flute\Core\Modules\Studio\Wire\StudioSiteSurface;
use Flute\Core\Modules\Studio\Wire\StudioStartersSurface;
use Flute\Core\ModulesManager\Events\ModuleActivate;
use Flute\Core\ModulesManager\Events\ModuleInstall;
use Flute\Core\ModulesManager\Events\ModuleUpdate;
use Flute\Core\Services\ConfigurationService;

/**
 * The install lays its starter before any module is there: a page left as laid is written again, and published,
 * once a module installed later changes what the starter would put on it (its server list, a server picked).
 */
final class StarterFollowUp
{
    private const KEY = 'studio.starter_followup';

    public function __construct(
        private readonly StarterApplier $applier,
        private readonly ConfigurationService $config,
    ) {
    }

    public static function listen(): void
    {
        foreach ([ModuleInstall::NAME, ModuleActivate::NAME, ModuleUpdate::NAME] as $event) {
            events()->addListener($event, static fn() => app(self::class)->markDue());
        }
    }

    /** The module's blocks register when it boots: the look happens on a later request, for someone who may publish. */
    public function onAdminRequest(): void
    {
        $can = static fn(string $right): bool => user()->can($right);

        if (!$this->isDue() || !$can(StudioStartersSurface::PERMISSION) || !$can(StudioSiteSurface::PUBLISH)) {
            return;
        }

        try {
            $this->run(StudioSiteSurface::allowed('components', $can));
        } catch (\Throwable $e) {
            logs('sections')->warning('studio.starter_followup_failed', ['error' => $e->getMessage()]);
        }
    }

    /** Called once the install has published the starter. */
    public function remember(string $key): void
    {
        $pages = [];
        $prints = $this->applier->fingerprints($key) ?? [];

        foreach ($this->applier->plan($key) ?? [] as $row) {
            if ($row['page'] !== null && isset($prints[$row['role']])) {
                $pages[$row['role']] = [
                    'page' => $row['page'],
                    'revision' => self::revision($row['page']) ?? -1,
                    'print' => $prints[$row['role']],
                ];
            }
        }

        $this->save($pages === [] ? null : ['key' => $key, 'due' => true, 'pages' => $pages]);
    }

    /** A module came, went or changed: the next admin request looks again. */
    public function markDue(): void
    {
        $record = $this->record();

        if ($record !== null && !$record['due']) {
            $this->save(['due' => true] + $record);
        }
    }

    public function isDue(): bool
    {
        return $this->record()['due'] ?? false;
    }

    /**
     * @return list<string> roles written again
     * @phpstan-impure
     * @throws \Throwable what the apply threw; the record is already marked done, so it is not retried
     */
    public function run(bool $canComponents): array
    {
        $record = $this->record();

        if ($record === null || !$record['due']) {
            return [];
        }

        // One look per change: a failing apply would otherwise take a checkpoint on every admin request.
        $this->save(['due' => false] + $record);
        $pages = $this->untouched($record['key'], $record['pages']);
        $prints = $this->applier->fingerprints($record['key']) ?? [];
        $roles = array_keys(array_filter(
            $pages,
            static fn(array $seen, string $role): bool => ( $prints[$role] ?? $seen['print'] ) !== $seen['print'],
            ARRAY_FILTER_USE_BOTH,
        ));

        if ($roles !== []) {
            $this->applier->apply($record['key'], $roles, false, true, $canComponents);

            foreach ($roles as $role) {
                $id = $pages[$role]['page'];
                $pages[$role] = ['page' => $id, 'revision' => self::revision($id) ?? -1, 'print' => $prints[$role]];
            }
        }

        $this->save($pages === [] ? null : ['key' => $record['key'], 'due' => false, 'pages' => $pages]);

        return $roles;
    }

    /**
     * Pages still as the starter left them: same page at the role's address, no save since.
     *
     * @param array<string, array{page: int, revision: int, print: string}> $pages
     * @return array<string, array{page: int, revision: int, print: string}>
     */
    private function untouched(string $key, array $pages): array
    {
        $targets = array_column($this->applier->plan($key) ?? [], 'page', 'role');

        return array_filter(
            $pages,
            static fn(array $seen, string $role): bool => (
                ( $targets[$role] ?? null ) === $seen['page']
                && self::revision($seen['page']) === $seen['revision']
            ),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** @return array{key: string, due: bool, pages: array<string, array{page: int, revision: int, print: string}>}|null */
    private function record(): ?array
    {
        $record = $this->config->get(self::KEY);

        if (!is_array($record) || !is_string($record['key'] ?? null) || !is_array($record['pages'] ?? null)) {
            return null;
        }

        $pages = [];

        foreach ($record['pages'] as $role => $seen) {
            if (is_array($seen) && is_int($seen['page'] ?? null) && is_int($seen['revision'] ?? null)) {
                $pages[(string) $role] = [
                    'page' => $seen['page'],
                    'revision' => $seen['revision'],
                    'print' => (string) ( $seen['print'] ?? '' ),
                ];
            }
        }

        return ['key' => $record['key'], 'due' => ( $record['due'] ?? false ) === true, 'pages' => $pages];
    }

    private function save(?array $record): void
    {
        $this->config->set(self::KEY, $record);
        $this->config->saveOne('studio');
    }

    private static function revision(int $id): ?int
    {
        FreshDraft::forget();
        $page = SectionPage::query()->where('id', $id)->fetchOne();

        return $page instanceof SectionPage ? $page->revision : null;
    }
}
