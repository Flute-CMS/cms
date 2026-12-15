<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Telegram;

use Flute\Core\Modules\Notifications\Services\TelegramNotifier;
use Flute\Core\Resilience\Locks;
use GuzzleHttp\ClientInterface;
use RuntimeException;
use Throwable;

/**
 * Reads updates by getUpdates for a bot without a webhook. From cron it keeps long-polling until about 50 s into the
 * process, so a command is answered within seconds, not at the next tick; elsewhere (the admin's "run now") it reads once.
 * A busy poll is skipped; a lock store that cannot answer or a refused getUpdates throws, so the task's state shows it.
 */
final class TelegramPoller
{
    private const OFFSET = 'telegram.updates.offset';

    /** Seconds into a cron process the long poll ends: the next tick starts at 60. */
    private const LONG_POLL = 50;

    /** One getUpdates holds at most this long: a proxy may drop a connection idle for longer. */
    private const STEP = 25;

    /** Seconds a request waits past its long poll for the proxy and Telegram's answer. */
    private const NETWORK_SPARE = 10;

    /** The lock outlives the long poll by this much: answering the last batch takes time too. */
    private const LOCK_SPARE = 70;

    public function __construct(
        private readonly TelegramUpdates $updates = new TelegramUpdates(),
        private readonly ?ClientInterface $client = null,
    ) {
    }

    /** @param bool $wait long-poll until the deadline (cron); false = read once */
    public function poll(bool $wait = PHP_SAPI === 'cli'): void
    {
        $mode = (string) config('app.telegram_updates', '');
        if (!TelegramNotifier::isConfigured() || !self::polls($mode, (string) config('app.telegram_proxy', ''))) {
            return;
        }
        $deadline = self::deadline(
            (float) ( $_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true) ),
            (int) ini_get('max_execution_time'),
            $wait,
        );
        $lock = Locks::claim('telegram.poll', max(0, (int) ceil($deadline - microtime(true))) + self::LOCK_SPARE);
        if ($lock === false) {
            return;
        }
        if ($lock === null) {
            throw new RuntimeException('The lock store did not answer: is storage/app writable for the cron user?');
        }

        try {
            $api = TelegramBotApi::configured($this->client);
            if ($mode !== 'polling') {
                // A site upgraded with a webhook, or a reconnect that failed half-way: getUpdates is refused while one is set.
                $api->call('deleteWebhook');
                config()->set('app.telegram_updates', 'polling');
                config()->saveOne('app');
            }
            $retried = false;
            while (true) {
                $wait = self::wait($deadline - microtime(true));
                try {
                    $batch = $api->call(
                        'getUpdates',
                        [
                            'offset' => (int) cache()->get(self::OFFSET, 0),
                            'timeout' => $wait,
                            'allowed_updates' => TelegramUpdates::ALLOWED,
                        ],
                        $wait > 0 ? $wait + self::NETWORK_SPARE : 0,
                    );
                } catch (TelegramApiException $e) {
                    if ($retried || !self::webhookConflict($e)) {
                        throw $e;
                    }
                    $retried = true;
                    $api->call('deleteWebhook');

                    continue;
                }
                $this->dispatch(is_array($batch) ? $batch : []);
                if (self::wait($deadline - microtime(true)) === 0) {
                    return;
                }
            }
        } finally {
            $lock->release();
        }
    }

    /** Polling is on by the stored mode, and always with a proxy: such a site never gets a webhook. */
    public static function polls(string $mode, string $proxy): bool
    {
        return $mode === 'polling' || $proxy !== '';
    }

    /** When the long poll stops: LONG_POLL s after the process started, sooner under a max_execution_time; without waiting at once. */
    public static function deadline(float $started, int $maxExecution, bool $wait): float
    {
        if (!$wait) {
            return $started;
        }
        $seconds = $maxExecution > 0 ? min(self::LONG_POLL, $maxExecution - self::NETWORK_SPARE - 5) : self::LONG_POLL;

        return $started + max(0, $seconds);
    }

    /** getUpdates `timeout` for the time left; 0 (answer at once) under two seconds. */
    public static function wait(float $left): int
    {
        return $left < 2 ? 0 : (int) min(self::STEP, floor($left));
    }

    /** 409 "can't use getUpdates method while webhook is active"; the other 409 is a second reader of the same token. */
    public static function webhookConflict(TelegramApiException $e): bool
    {
        return $e->status === 409 && str_contains(strtolower($e->getMessage()), 'webhook');
    }

    /** @param array<array-key, mixed> $batch */
    private function dispatch(array $batch): void
    {
        foreach ($batch as $update) {
            if (!is_array($update) || !is_int($update['update_id'] ?? null)) {
                continue;
            }
            cache()->set(self::OFFSET, $update['update_id'] + 1);

            try {
                $this->updates->handle($update);
            } catch (Throwable $e) {
                logs()->warning('Telegram update failed: ' . $e->getMessage());
            }
        }
    }
}
