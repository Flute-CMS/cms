<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Support;

use Flute\Core\Database\Entities\User;
use Flute\Core\Mail\EmailRenderer;
use Flute\Core\Modules\Notifications\NotificationChannels;
use Flute\Core\Modules\Notifications\Services\NotificationService;
use Flute\Core\Modules\Notifications\Services\TelegramNotifier;
use Flute\Core\Services\EmailService;
use Throwable;

/** The caller authorizes; this class only sends. */
final class BroadcastSender
{
    public const SENT = 'sent';
    public const FAILED = 'failed';
    /** The site cannot deliver through this channel right now. */
    public const UNAVAILABLE = 'unavailable';
    /** The recipient has no address on this channel (no e-mail, messenger not linked). */
    public const NO_ADDRESS = 'no_address';

    /** @var array<string, string> channel => outcome for the last recipient */
    private array $trace = [];

    /**
     * @return array<string, string> channel key => SENT | FAILED | UNAVAILABLE | NO_ADDRESS
     */
    public function trace(): array
    {
        return $this->trace;
    }

    /**
     * @param array<string, mixed> $draft
     * @param list<int>|null $onlyUserIds send to these users instead of the draft audience (test send)
     * @return int|null people reached, null when the audience resolved to nobody
     */
    public function send(array $draft, ?array $onlyUserIds = null): ?int
    {
        $audience = $onlyUserIds !== null ? ['target' => 'users', 'users' => $onlyUserIds] : $draft;
        $count = 0;
        $found = false;

        foreach (( new BroadcastRecipientResolver() )->batches($audience) as $batch) {
            $found = true;
            $count += $this->sendTo($draft, $batch);
        }

        return $found ? $count : null;
    }

    /**
     * @param array<string, mixed> $draft
     * @param list<int> $batch
     * @return int people reached on at least one channel
     */
    public function sendTo(array $draft, array $batch): int
    {
        if ($batch === []) {
            return 0;
        }

        $title = (string) ( $draft['title'] ?? '' );
        $content = (string) ( $draft['content'] ?? '' );
        $icon = (string) ( $draft['icon'] ?? '' ) ?: 'sl.linear.bell';
        $url = isset($draft['url']) && is_string($draft['url']) && $draft['url'] !== '' ? $draft['url'] : null;

        $available = BroadcastDraft::availableChannels();
        $asked = array_values(array_filter((array) ( $draft['channels'] ?? ['inapp'] ), 'is_string'));
        $channels = array_values(array_filter($asked, static fn(string $c): bool => isset($available[$c])));
        $channels = $channels !== [] ? $channels : ['inapp'];
        $this->trace = array_fill_keys(array_diff($asked, $channels), self::UNAVAILABLE);

        $hasInApp = in_array('inapp', $channels, true);
        $hasEmail = in_array('email', $channels, true) && EmailService::isConfigured();
        $hasTelegram = in_array('telegram', $channels, true) && TelegramNotifier::isConfigured();
        $registered = array_intersect_key(app(NotificationChannels::class)->all(), array_flip($channels));
        $pushService = null;
        if (in_array('push', $channels, true) && !isset($registered['push'])) {
            try {
                $pushService = app('push.service');
            } catch (Throwable) {
                $pushService = null;
            }
        }

        $notifications = app(NotificationService::class);
        $personal = BroadcastVariables::used($title, $content);
        $reached = [];

        // One shared text goes through the batch insert (and its queue above the threshold); personal texts row by row.
        if ($hasInApp && !$personal) {
            try {
                $notifications->createTextNotificationsForUserIds($batch, $title, $content, $icon, $url);
                foreach ($batch as $uid) {
                    $reached[$uid] = true;
                }
                $this->trace['inapp'] = self::SENT;
            } catch (Throwable $e) {
                logs()->error($e);
                $this->trace['inapp'] = self::FAILED;
            }
        }

        if ($hasInApp && $personal || $hasEmail || $hasTelegram || $pushService !== null || $registered !== []) {
            foreach (( new BroadcastRecipientResolver() )->fetchUsersByIds($batch) as $user) {
                $vars = $personal ? BroadcastVariables::of($user) : [];
                $userTitle = BroadcastVariables::fill($title, $vars);
                $userContent = BroadcastVariables::fill($content, $vars);

                if ($hasInApp && $personal) {
                    try {
                        $notifications->insertTextNotificationsForUserIds(
                            [$user->id],
                            $userTitle,
                            BroadcastVariables::fill($content, $vars, true),
                            $icon,
                            $url,
                        );
                        $reached[$user->id] = true;
                        $this->trace['inapp'] = self::SENT;
                    } catch (Throwable $e) {
                        logs()->error($e);
                        $this->trace['inapp'] = self::FAILED;
                    }
                }

                if ($this->deliver(
                    $user,
                    $title,
                    $content,
                    $vars,
                    $icon,
                    $url,
                    $hasEmail,
                    $hasTelegram,
                    $pushService,
                )) {
                    $reached[$user->id] = true;
                }
                foreach ($registered as $channel) {
                    $this->trace[$channel->key()] = self::NO_ADDRESS;
                    try {
                        if ($channel->available($user)) {
                            $channel->send($user, strip_tags($userTitle), strip_tags($userContent), $url);
                            $reached[$user->id] = true;
                            $this->trace[$channel->key()] = self::SENT;
                        }
                    } catch (Throwable $e) {
                        logs()->error($e);
                        $this->trace[$channel->key()] = self::FAILED;
                    }
                }
            }

            orm()->getHeap()->clean();
        }

        return count($reached);
    }

    /**
     * @param array<string, mixed> $draft
     */
    public function countRecipients(array $draft): int
    {
        return ( new BroadcastRecipientResolver() )->count($draft);
    }

    /** @param array<string, string> $vars this user's values; e-mail fills them itself, with its own escaping */
    private function deliver(
        User $user,
        string $rawTitle,
        string $rawContent,
        array $vars,
        string $icon,
        ?string $url,
        bool $email,
        bool $telegram,
        mixed $push,
    ): bool {
        $title = BroadcastVariables::fill($rawTitle, $vars);
        $content = BroadcastVariables::fill($rawContent, $vars);
        $sent = false;

        if ($email) {
            $this->trace['email'] = self::NO_ADDRESS;
        }
        if ($email && $user->email) {
            try {
                $mail = app(EmailRenderer::class)->compose(
                    strip_tags($rawTitle),
                    '',
                    $rawContent,
                    $vars
                    + [
                        'name' => $user->name,
                    ],
                );
                email()->send($user->email, $mail['subject'], $mail['html'], text: $mail['text']);
                $sent = true;
                $this->trace['email'] = self::SENT;
            } catch (Throwable $e) {
                logs()->error($e);
                $this->trace['email'] = self::FAILED;
            }
        }

        if ($telegram) {
            $this->trace['telegram'] = self::NO_ADDRESS;
        }
        if ($telegram && ( $chatId = TelegramNotifier::chatIdFor($user) ) !== null) {
            try {
                $delivered = app(TelegramNotifier::class)->send($chatId, TelegramNotifier::formatMessage(
                    $title,
                    $content,
                ));
                $sent = $delivered || $sent;
                $this->trace['telegram'] = $delivered ? self::SENT : self::FAILED;
            } catch (Throwable $e) {
                logs()->error($e);
                $this->trace['telegram'] = self::FAILED;
            }
        }

        if ($push !== null) {
            try {
                $push->sendToUser($user, $title, $content, $icon, $url);
                $sent = true;
                $this->trace['push'] = self::SENT;
            } catch (Throwable $e) {
                logs()->error($e);
                $this->trace['push'] = self::FAILED;
            }
        }

        return $sent;
    }
}
