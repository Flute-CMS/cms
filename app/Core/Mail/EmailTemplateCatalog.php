<?php

declare(strict_types = 1);

namespace Flute\Core\Mail;

use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Modules\Notifications\Services\NotificationChannelDispatcher;
use Throwable;

/**
 * Every e-mail the engine can send, with its variables and code defaults.
 *
 * Two sources: the system (auth) e-mails declared here, and every notification
 * template that has the e-mail channel — so a module's template shows up by
 * registering it through NotificationTemplateProviderInterface, nothing else.
 */
final class EmailTemplateCatalog
{
    public const PASSWORD_RESET = 'system.password_reset';

    public const EMAIL_CONFIRMATION = 'system.email_confirmation';

    private const GLOBAL_VARS = [
        'site_name' => 'admin-emails.vars.site_name',
        'site_url' => 'admin-emails.vars.site_url',
    ];

    /** @var array<string, array{key: string, label: string, group: string, variables: array<string, string>}>|null */
    private ?array $cache = null;

    /**
     * @return array<string, array{key: string, label: string, group: string, variables: array<string, string>}>
     */
    public function all(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $user = ['name' => 'admin-emails.vars.name', 'url' => 'admin-emails.vars.action_url'];
        $items = [
            self::PASSWORD_RESET => [
                'key' => self::PASSWORD_RESET,
                'label' => __('admin-emails.system.password_reset'),
                'group' => 'system',
                'variables' => $user + self::GLOBAL_VARS,
            ],
            self::EMAIL_CONFIRMATION => [
                'key' => self::EMAIL_CONFIRMATION,
                'label' => __('admin-emails.system.email_confirmation'),
                'group' => 'system',
                'variables' => $user + self::GLOBAL_VARS,
            ],
        ];

        foreach ($this->notificationTemplates() as $template) {
            $variables = ['name' => 'admin-emails.vars.name'];
            foreach ($template->getVariables() as $name => $description) {
                $variables[(string) $name] = is_string($description) ? $description : (string) $name;
            }

            $items[$template->key] = [
                'key' => $template->key,
                'label' => $this->plainLabel($this->translate($this->originalTitle($template), null)),
                'group' => 'notifications',
                'variables' => $variables + self::GLOBAL_VARS,
            ];
        }

        return $this->cache = $items;
    }

    /**
     * @return array{key: string, label: string, group: string, variables: array<string, string>}|null
     */
    public function find(string $key): ?array
    {
        return $this->all()[$key] ?? null;
    }

    /**
     * Code default in one locale. Translation strings are trusted markup; the
     * result still goes through the sanitizer like any stored body.
     *
     * @return array{subject: string, preheader: string, body: string}
     */
    public function defaults(string $key, string $locale): array
    {
        return match ($key) {
            self::PASSWORD_RESET => [
                'subject' => __('auth.reset.subject', [], $locale),
                'preheader' => '',
                'body' => $this->paragraphs([
                    __('auth.dear', [':name' => '{name}'], $locale),
                    __('auth.reset.message', [], $locale),
                    '{{button:' . __('auth.reset.reset_password', [], $locale) . '|{url}}}',
                    __('auth.with_best', [':name' => '{site_name}'], $locale),
                ]),
            ],
            self::EMAIL_CONFIRMATION => [
                'subject' => __('auth.confirmation.subject', [], $locale),
                'preheader' => '',
                'body' => $this->paragraphs([
                    __('auth.dear', [':name' => '{name}'], $locale),
                    __('auth.confirmation.thanks_for_register', [], $locale),
                    '{{button:' . __('auth.confirmation.verify_account', [], $locale) . '|{url}}}',
                    __('auth.confirmation.ignore', [], $locale),
                    __('auth.with_best', [':name' => '{site_name}'], $locale),
                ]),
            ],
            default => $this->notificationDefaults($key, $locale),
        };
    }

    /**
     * Preview values. URL-typed variables get a real absolute URL so the button
     * in the preview is clickable.
     *
     * @return array<string, string>
     */
    public function samples(string $key): array
    {
        $known = [
            'name' => 'Alex',
            'site_name' => transConfig('app.name'),
            'site_url' => rtrim((string) config('app.url'), '/'),
            'ip' => '203.0.113.24',
            'device' => 'Chrome · Windows',
            'time' => date('d.m.Y H:i'),
            'date' => date('d.m.Y', time() + ( 3 * 86400 )),
            'amount' => '500',
            'balance' => '1250',
            'gateway' => 'Card',
            'transaction_id' => '1024',
            'sender' => 'Player42',
            'item' => 'VIP',
        ];

        $samples = [];
        foreach (array_keys($this->find($key)['variables'] ?? []) as $name) {
            $samples[$name] = match (true) {
                isset($known[$name]) => $known[$name],
                self::isUrlVariable($name) => (string) url('/'),
                default => $name,
            };
        }

        return $samples;
    }

    /**
     * Variables whose value is a URL built by the engine. Only these may feed a
     * button link; everything else is text.
     */
    public static function isUrlVariable(string $name): bool
    {
        return $name === 'url' || str_ends_with($name, '_url');
    }

    /**
     * @return array{subject: string, preheader: string, body: string}
     */
    private function notificationDefaults(string $key, string $locale): array
    {
        $template = $this->notificationTemplate($key);
        if ($template === null) {
            return ['subject' => '', 'preheader' => '', 'body' => ''];
        }

        $blocks = [nl2br($this->translate($template->content, $locale))];
        foreach (( new NotificationChannelDispatcher() )->extractButtons($template->getComponents()) as $button) {
            $url = (string) ( $button['url'] ?? $button['action']['url'] ?? '' );
            if ($url === '') {
                continue;
            }
            $blocks[] =
                '{{button:' . $this->translate((string) ( $button['label'] ?? $url ), $locale) . '|' . $url . '}}';
        }

        return [
            'subject' => $this->translate($template->title, $locale),
            'preheader' => '',
            'body' => $this->paragraphs($blocks),
        ];
    }

    /**
     * @param list<string> $blocks
     */
    private function paragraphs(array $blocks): string
    {
        return implode('', array_map(static fn(string $b): string => '<p>' . $b . '</p>', $blocks));
    }

    private function translate(string $value, ?string $locale): string
    {
        return transValue($value, $locale);
    }

    private function plainLabel(string $title): string
    {
        return trim(strip_tags($title));
    }

    private function originalTitle(NotificationTemplate $template): string
    {
        $original = $template->getOriginalData()['title'] ?? null;
        if (!is_string($original) || $original === '') {
            return $template->title;
        }

        // A key whose language file is gone names nothing: the stored title still does.
        $deadKey = !str_contains($original, ' ') && str_contains($original, '.') && __($original) === $original;

        return $deadKey ? $template->title : $original;
    }

    private function notificationTemplate(string $key): ?NotificationTemplate
    {
        try {
            return NotificationTemplate::findOne(['key' => $key]);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return list<NotificationTemplate>
     */
    private function notificationTemplates(): array
    {
        try {
            $all = NotificationTemplate::query()->orderBy('module', 'ASC')->orderBy('priority', 'ASC')->fetchAll();
        } catch (Throwable) {
            return [];
        }

        return array_values(array_filter($all, static fn(NotificationTemplate $t): bool => $t->hasChannel('email')));
    }
}
