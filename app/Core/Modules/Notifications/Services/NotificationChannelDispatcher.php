<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Services;

use Flute\Core\Bots\Discord\DiscordChannel;
use Flute\Core\Bots\Values\BotButton;
use Flute\Core\Database\Entities\Notification;
use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Database\Entities\User;
use Flute\Core\Mail\EmailHtmlSanitizer;
use Flute\Core\Markdown\Parser;
use Flute\Core\Modules\Notifications\Contracts\DeliveryChannel;
use Flute\Core\Modules\Notifications\NotificationChannels;
use Flute\Core\Services\EmailService;
use Throwable;

class NotificationChannelDispatcher
{
    public function sendToChannel(string $channel, NotificationTemplate $template, User $user, array $data): void
    {
        switch ($channel) {
            case 'inapp':
                $this->sendInApp($template, $user, $data);

                break;

            case 'email':
                $this->sendEmail($template, $user, $data);

                break;

            case 'telegram':
                $this->sendTelegram($template, $user, $data);

                break;

            default:
                $registered = app(NotificationChannels::class)->get($channel);
                if ($registered !== null) {
                    $this->sendRegistered($registered, $template, $user, $data);
                } elseif ($channel === 'push') {
                    $this->sendPush($template, $user, $data);
                } else {
                    logs()->warning("Unknown notification channel: {$channel}");
                }
        }
    }

    protected function sendRegistered(
        DeliveryChannel $channel,
        NotificationTemplate $template,
        User $user,
        array $data,
    ): void {
        if (!$channel->available($user)) {
            return;
        }

        $title = $template->getParsedTitle($data, self::locale($user));
        $body = $template->getParsedContent($data, self::locale($user));
        $bot = self::bot($data, $user);
        if ($bot !== null && $channel instanceof DiscordChannel) {
            $channel->sendReply(
                $user,
                DiscordChannel::notice($title, $body, self::url($data), [$bot[1]], self::locale($user)),
                $bot[0],
            );

            return;
        }

        $channel->send($user, $title, $body, self::url($data));
    }

    /**
     * `$data['bot']` = {command, button, label: translation key, args}: a button in the bot message that presses that command.
     *
     * @return ?array{0: string, 1: BotButton}
     */
    private static function bot(array $data, User $user): ?array
    {
        $bot = $data['bot'] ?? null;
        if (
            !is_array($bot)
            || !is_string($bot['command'] ?? null)
            || !is_string($bot['button'] ?? null)
            || !is_string($bot['label'] ?? null)
        ) {
            return null;
        }
        $args = [];
        foreach (is_array($bot['args'] ?? null) ? $bot['args'] : [] as $name => $value) {
            if (is_scalar($value)) {
                $args[(string) $name] = (string) $value;
            }
        }

        return [
            $bot['command'],
            BotButton::press(__($bot['label'], [], self::locale($user)), $bot['button'], $args, BotButton::PRIMARY),
        ];
    }

    private static function url(array $data): ?string
    {
        $url = is_string($data['url'] ?? null) ? $data['url'] : '';

        return preg_match('#^(https?://|/(?![/\\\\]))#i', $url) === 1 ? $url : null;
    }

    protected function sendInApp(NotificationTemplate $template, User $user, array $data): void
    {
        $freshUser = User::findByPK($user->id);
        if (!$freshUser) {
            logs()->warning("Cannot send inapp notification: user #{$user->id} not found");

            return;
        }

        $notification = new Notification();
        $notification->user = $freshUser;
        $notification->title = $template->getParsedTitle($data, self::locale($user));
        $notification->content = self::inAppContent($template, $data, self::locale($user));
        $notification->icon = $template->icon;

        $components = $template->getComponents();
        $parsedComponents = !empty($components) ? $template->getParsedComponents($data, self::locale($user)) : [];

        if ($components && $this->hasButtons($components)) {
            $notification->type = 'button';
            $notification->setExtraData([
                'buttons' => $this->extractButtons($parsedComponents),
                'components' => $parsedComponents,
                'layout' => $template->layout,
                'template_key' => $template->key,
            ]);
        } else {
            $notification->type = 'text';
            $notification->setExtraData(
                $components
                    ? [
                        'components' => $parsedComponents,
                        'layout' => $template->layout,
                        'template_key' => $template->key,
                    ]
                    : ['template_key' => $template->key],
            );
        }

        $notification->saveOrFail();

        if (function_exists('notification')) {
            try {
                notification()->refresh();
            } catch (Throwable $e) {
                logs()->warning($e);
            }
        }
    }

    protected function sendEmail(NotificationTemplate $template, User $user, array $data): void
    {
        if (!function_exists('email') || !EmailService::isConfigured()) {
            return;
        }

        $userEmail = $user->email ?? null;
        if (!$userEmail) {
            return;
        }

        try {
            email()->sendTemplate($userEmail, $template->key, $data + ['name' => $user->name], $user->locale);
        } catch (Throwable $e) {
            logs()->error('Failed to send email notification: ' . $e->getMessage());
        }
    }

    protected function sendTelegram(NotificationTemplate $template, User $user, array $data): void
    {
        if (!TelegramNotifier::isConfigured()) {
            return;
        }

        $chatId = TelegramNotifier::chatIdFor($user);
        if ($chatId === null) {
            return;
        }

        $title = $template->getParsedTitle($data, self::locale($user));
        $body = $template->getParsedContent($data, self::locale($user));
        $bot = self::bot($data, $user);
        if ($bot !== null) {
            app(TelegramNotifier::class)->push(
                $chatId,
                DiscordChannel::notice($title, $body, self::url($data), [$bot[1]], self::locale($user)),
                $bot[0],
            );

            return;
        }

        app(TelegramNotifier::class)->send($chatId, TelegramNotifier::formatMessage($title, $body));
    }

    protected function sendPush(NotificationTemplate $template, User $user, array $data): void
    {
        try {
            $pushService = app('push.service');
            $pushService->sendToUser(
                $user,
                $template->getParsedTitle($data, self::locale($user)),
                $template->getParsedContent($data, self::locale($user)),
                $template->icon,
            );
        } catch (Throwable $e) {
            logs()->warning($e);
        }
    }

    /**
     * The in-app HTML: Markdown renders while placeholders are still opaque words; values go in afterwards as text.
     *
     * @param array<string, mixed> $data
     */
    public static function inAppContent(NotificationTemplate $template, array $data, ?string $locale = null): string
    {
        $names = [];
        $source = (string) preg_replace_callback(
            '/\{(\w+)\}|:([a-z_]+)/u',
            static function (array $m) use ($data, &$names): string {
                $name = $m[2] ?? $m[1];
                if (!array_key_exists($name, $data) || is_array($data[$name])) {
                    return $m[0];
                }
                $names[] = $name;

                return 'flutevalue' . ( count($names) - 1 ) . 'x';
            },
            $template->getParsedContent([], $locale),
        );

        $fill = static fn(string $html, bool $escape): string => (string) preg_replace_callback(
            '/flutevalue(\d+)x/',
            static function (array $m) use ($data, $names, $escape): string {
                if (!isset($names[(int) $m[1]])) {
                    return $m[0];
                }
                $value = (string) $data[$names[(int) $m[1]]];

                return $escape ? htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : $value;
            },
            $html,
        );

        // An address is not text: escaping keeps `javascript:` whole. A link or a picture built
        // from a value keeps it only as a web address, a picture only as one of this site.
        $html = (string) preg_replace_callback(
            '/\b(href|src)="([^"]*flutevalue\d+x[^"]*)"/i',
            static function (array $m) use ($fill): string {
                $image = strtolower($m[1]) === 'src';
                $url = trim($fill(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'), false));
                $safe =
                    EmailHtmlSanitizer::isSafeUrl($url, $image)
                    && !str_contains($url, '\\')
                    && ( !$image || str_starts_with($url, '/') );

                return $m[1] . '="' . htmlspecialchars($safe ? $url : '#', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
            },
            ( new Parser() )->parse($source),
        );

        return $fill($html, true);
    }

    /** The recipient's language, never the request's: the sender is often someone else. */
    private static function locale(User $user): string
    {
        return $user->locale ?? (string) config('lang.locale', 'en');
    }

    public function hasButtons(array $components): bool
    {
        foreach ($components as $component) {
            if (is_array($component)) {
                if (( $component['type'] ?? '' ) === 'actions') {
                    return isset($component['buttons']) && is_array($component['buttons']);
                }
                if ($this->hasButtons($component)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function extractButtons(array $components): array
    {
        $buttons = [];

        foreach ($components as $component) {
            if (is_array($component)) {
                if (( $component['type'] ?? '' ) === 'actions' && isset($component['buttons'])) {
                    if (is_array($component['buttons'])) {
                        $buttons = array_merge($buttons, $component['buttons']);
                    }
                } else {
                    $buttons = array_merge($buttons, $this->extractButtons($component));
                }
            }
        }

        return $buttons;
    }
}
