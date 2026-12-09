<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Update\Support;

use Flute\Admin\Packages\Logs\Support\JournalPresenter;
use Flute\Admin\Packages\Update\Queries\UpdateListQuery;
use Flute\Admin\UI\PageContext;
use Flute\Core\App;
use Flute\Core\Database\Entities\AuditLog;
use Flute\Core\ModulesManager\ModuleInstallRunner;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Platform\Exceptions\PlatformException;
use Flute\Core\Platform\Storage\PlatformInstallationStore;
use Flute\Core\Update\Exceptions\ReleaseVerificationException;
use Flute\Core\Update\Runner\UpdateOutcome;
use Flute\Core\Update\Services\UpdateService;
use FluteUpdateRunner;
use GuzzleHttp\Exception\GuzzleException;
use Throwable;

/**
 * Everything the update center shows, gathered once per render.
 */
final class UpdateOverview
{
    private const DOWNLOAD_SECONDS = 3.0;

    /** @return array<string, mixed> */
    public function build(PageContext $ctx): array
    {
        $now = time();

        $service = app(UpdateService::class);
        $service->setChannel((string) config('app.update_channel', 'stable'));
        $hasKey = app(PlatformInstallationStore::class)->isActivated();

        $core = new CoreUpdate();
        $core->feed()->refresh((string) config('app.update_channel', 'stable'));

        $notes = null;
        $components = [];
        foreach (( new UpdateListQuery($service) )->all() as $row) {
            if (( $row['type'] ?? '' ) === 'cms') {
                $notes = $row;
            } elseif ($hasKey) {
                $components[] = $row;
            }
        }

        UpdateOutcome::forApp()->record();
        $journal = $core->shown();
        $runner = $journal !== null ? FluteUpdateRunner::status($journal) : null;
        [$offer, $download] = $runner === null ? $this->download($core) : [null, null];
        $release = $runner === null && $offer === null ? $core->release() : null;
        $issues = $release !== null
            ? array_map(CoreUpdate::describe(...), $core->shownPreflight($release, fresh: !$ctx->has('_fragment')))
            : [];

        $downloading = $download !== null && $download['started'] && $download['error'] === null;
        [$packageStatus, $retryAfter] = $this->modulePackages($components);
        $check = $service->lastCheck();
        $record = UpdateProgress::current();
        $progress = $record !== null ? UpdateProgress::view($record, $now) : null;
        $componentRun = $record !== null && in_array($progress['status'], ['queued', 'running'], true);

        return [
            'state' => match (true) {
                $runner !== null => 'runner',
                $offer !== null => 'download',
                $release !== null => 'engine',
                !$hasKey => 'nokey',
                $check !== null && !$check['ok'] && $components === [] => 'error',
                default => 'clear',
            },
            'version' => App::VERSION,
            'channel' => $service->getChannel(),
            'release' => $release,
            'offer' => $offer,
            'download' => $download,
            'issues' => $issues,
            'runner' => $runner,
            'token' => $runner !== null ? $core->token() : '',
            'restorable' => $runner === null ? $core->starter()->available() : [],
            'cms' => ( $notes['available'] ?? '' ) === (string) ( $offer['version'] ?? $release?->version )
                ? $notes
                : null,
            'components' => $components,
            'record' => $record,
            'progress' => $progress,
            'poll' => $retryAfter > 0 || $componentRun || $downloading,
            'pollMs' => match (true) {
                $downloading => 1000,
                $retryAfter > 0 => $retryAfter * 1000,
                default => 3000,
            },
            'packageStatus' => $packageStatus,
            'busy' => $componentRun ? (string) $record['target'] : null,
            'check' => $check,
            'checkedAgo' => $check === null ? null : carbon('@' . $check['at'])->diffForHumans(),
            'backupsEnabled' => (bool) config('app.create_backup'),
            'history' => $this->history(),
        ];
    }

    /**
     * Each render of a started download brings the next parts, as long as the page polls.
     *
     * @return array{array<string, mixed>|null, array{started: bool, received: int, error: ?string}|null}
     */
    private function download(CoreUpdate $core): array
    {
        $offer = $core->offered();
        if ($offer === null) {
            return [null, null];
        }

        $feed = $core->feed();
        $error = null;
        if ($feed->started($offer)) {
            try {
                if ($feed->advance($offer, self::DOWNLOAD_SECONDS)) {
                    return [null, null];
                }
            } catch (Throwable $e) {
                logs('platform')->warning('Engine release download: ' . $e->getMessage());
                $error = __('admin-update.download.' . match (true) {
                    $e->getPrevious() instanceof ReleaseVerificationException => 'bad_package',
                    $e instanceof PlatformException, $e instanceof GuzzleException => 'no_connection',
                    default => 'interrupted',
                });
            }
        }

        return [
            $offer,
            ['started' => $feed->started($offer), 'received' => $feed->received($offer), 'error' => $error],
        ];
    }

    /** @return array{string, int} */
    private function modulePackages(array &$components): array
    {
        $states = ModuleInstallRunner::states();
        $busy = [];
        $retryAfter = 0;
        $driven = false;
        foreach ($components as $index => &$row) {
            if (( $row['type'] ?? '' ) !== 'module') {
                continue;
            }

            $slug = substr((string) ( $row['id'] ?? '' ), 7);
            $run = $states[strtolower($slug)] ?? null;
            if ($run === null) {
                continue;
            }
            // One per render: several in a row outlast the browser's wait for the panel.
            if (!$driven && $run['state'] === ModuleInstallRunner::PREPARING) {
                $run = ModuleInstallRunner::drive($slug);
                $driven = $run['state'] !== ModuleInstallRunner::PREPARING;
                if ($run['state'] === ModuleInstallRunner::DONE) {
                    unset($components[$index]);
                    continue;
                }
            }

            $row['packageState'] = $run;
            if (ModuleInstallRunner::isBusy($run['state'])) {
                $busy[$slug] = $run['state'];
                $delay = $run['retry_after'] ?? 3;
                $retryAfter = $retryAfter === 0 ? $delay : min($retryAfter, $delay);
            }
        }
        unset($row);
        $components = array_values($components);

        return [json_encode($busy) ?: '', $retryAfter];
    }

    /** @return list<array{label: string, target: string, detail: string, tone: string, actor: string, when: string}> */
    private function history(): array
    {
        try {
            $logs = AuditLog::query()
                ->load('actor')
                ->where('entity', 'update')
                ->orderBy('createdAt', 'DESC')
                ->limit(8)
                ->fetchAll();
        } catch (Throwable) {
            return [];
        }

        $items = [];
        foreach ($logs as $log) {
            $payload = (array) ( $log->getPayload() ?? [] );
            $kind = substr($log->action, strlen('admin.update.'));
            $when = JournalPresenter::when($log->createdAt);
            $type = (string) ( $payload['type'] ?? '' );
            $target = $kind === 'channel_switched'
                ? self::channel((string) ( $payload['from'] ?? '' ))
                . ' → '
                . self::channel((string) ( $payload['to'] ?? '' ))
                : (
                    $type === 'cms'
                        ? 'Flute CMS'
                        : app(ModuleManager::class)->titleOf((string) ( $payload['target'] ?? $type ))
                );

            $items[] = [
                'label' => __('admin-update.history.' . ( empty($payload['restore']) ? '' : 'restore_' ) . $kind),
                'target' => trim($target . ' ' . (string) ( $payload['version'] ?? '' )),
                'detail' => $kind === 'failed' ? $this->reason($payload) : '',
                'tone' => match ($kind) {
                    'completed' => 'success',
                    'failed' => 'danger',
                    default => 'muted',
                },
                'actor' => $log->actor->name ?? __('admin-audit.labels.system'),
                'when' => $when['day'] . ', ' . $when['time'],
            ];
        }

        return $items;
    }

    /** @param array<string, mixed> $payload */
    private function reason(array $payload): string
    {
        $key = 'admin-update.preflight.' . (string) ( $payload['code'] ?? '' );
        $known = ( $payload['code'] ?? '' ) !== '' && __($key) !== $key;

        return mb_substr($known ? __($key) : (string) ( $payload['message'] ?? '' ), 0, 140);
    }

    private static function channel(string $channel): string
    {
        $key = 'admin-update.channel_' . $channel;
        $label = __($key);

        return $label === $key ? ucfirst($channel) : $label;
    }
}
