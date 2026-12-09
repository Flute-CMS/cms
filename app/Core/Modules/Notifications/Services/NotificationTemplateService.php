<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Services;

use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserNotificationSetting;
use Flute\Core\Modules\Notifications\Contracts\NotificationTemplateProviderInterface;
use Flute\Core\Modules\Notifications\NotificationChannels;
use Flute\Core\Support\Concerns\DefersRegistration;
use Throwable;

class NotificationTemplateService
{
    use DefersRegistration;

    protected const CACHE_PREFIX = 'notification.template.';

    protected const CACHE_TTL = 3600;

    protected array $providers = [];

    protected ?NotificationChannelDispatcher $channelDispatcher = null;

    protected ?NotificationTemplateCatalog $catalog = null;

    protected ?TemplateDataParser $parser = null;

    protected function parser(): TemplateDataParser
    {
        return $this->parser ??= new TemplateDataParser();
    }

    protected function channelDispatcher(): NotificationChannelDispatcher
    {
        return $this->channelDispatcher ??= new NotificationChannelDispatcher();
    }

    protected function catalog(): NotificationTemplateCatalog
    {
        return $this->catalog ??= new NotificationTemplateCatalog();
    }

    /** A read-only copy: it may come from the cache, detached from the ORM, so it is never saved. */
    public function getByKey(string $key): ?NotificationTemplate
    {
        $cacheKey = self::CACHE_PREFIX . md5($key);

        try {
            $cached = cache()->get($cacheKey);
            if ($cached instanceof NotificationTemplate) {
                return $cached;
            }
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — cache is a fast path; the database answers.
        }

        $template = NotificationTemplate::findOne(['key' => $key]);

        if ($template) {
            try {
                cache()->set($cacheKey, $template, self::CACHE_TTL);
            } catch (Throwable) {
                // @mago-expect lint:no-empty-catch-clause — cache is a fast path; the database answers.
            }
        }

        return $template;
    }

    public function getAll(?string $module = null): array
    {
        $query = NotificationTemplate::query()->orderBy('module', 'ASC')->orderBy('priority', 'ASC');

        if ($module !== null) {
            if ($module === 'core') {
                $query->where(['module' => null]);
            } else {
                $query->where(['module' => $module]);
            }
        }

        return $query->fetchAll();
    }

    /**
     * @return array<string, NotificationTemplate[]>
     */
    public function getGroupedByModule(): array
    {
        $templates = $this->getAll();
        $grouped = [];

        foreach ($templates as $template) {
            $module = $template->module ?? 'core';
            if (!isset($grouped[$module])) {
                $grouped[$module] = [];
            }
            $grouped[$module][] = $template;
        }

        uksort($grouped, static function ($a, $b) {
            if ($a === 'core') {
                return -1;
            }
            if ($b === 'core') {
                return 1;
            }

            return strcmp($a, $b);
        });

        return $grouped;
    }

    public function getModules(): array
    {
        $templates = $this->getAll();
        $modules = ['core'];

        foreach ($templates as $template) {
            if ($template->module && !in_array($template->module, $modules, true)) {
                $modules[] = $template->module;
            }
        }

        return $modules;
    }

    public function send(string $templateKey, User $user, array $data = [], ?array $overrideChannels = null): bool
    {
        $template = $this->getByKey($templateKey);

        // If template not found, try syncing providers first (table might have just been created)
        if (!$template && ( $this->providers !== [] || $this->deferred !== [] )) {
            try {
                $this->syncAllProviders();
                $template = $this->getByKey($templateKey);
            } catch (Throwable $e) {
                logs()->warning($e);
            }
        }

        if (!$template) {
            logs()->warning("Notification template not found: {$templateKey}");

            return false;
        }

        if (!$template->is_enabled) {
            return false;
        }

        $channels = $overrideChannels ?? app(NotificationChannels::class)->of($template);
        if (empty($channels)) {
            $channels = ['inapp'];
        }

        $userSetting = $this->getUserNotificationSetting($user);

        foreach ($channels as $channel) {
            if (!$template->hasChannel($channel) && $overrideChannels === null) {
                continue;
            }

            if ($userSetting && !$userSetting->isTemplateChannelEnabled($templateKey, $channel)) {
                continue;
            }

            try {
                $this->channelDispatcher()->sendToChannel($channel, $template, $user, $data);
            } catch (Throwable $e) {
                logs()->error("Failed to send notification via {$channel}: " . $e->getMessage());
            }
        }

        return true;
    }

    /** @param NotificationTemplateProviderInterface|class-string<NotificationTemplateProviderInterface> $provider */
    public function registerProvider(NotificationTemplateProviderInterface|string $provider): void
    {
        $this->defer($provider, $this->admit(...));
    }

    private function admit(NotificationTemplateProviderInterface $provider): void
    {
        $this->providers[] = $provider;
    }

    public function registerTemplate(array $templateData, ?string $module = null): NotificationTemplate
    {
        $parser = $this->parser();
        $key = $parser->requiredString($templateData, 'key');
        $title = $parser->requiredString($templateData, 'title');
        $content = $parser->requiredString($templateData, 'content');
        $icon = $parser->optionalString($templateData, 'icon');
        $layout = $parser->optionalString($templateData, 'layout') ?? 'standard';
        $variables = $parser->optionalArray($templateData, 'variables');
        $components = $parser->optionalArray($templateData, 'components');
        $channels = $parser->optionalArray($templateData, 'channels');
        $priority = $parser->priority($templateData['priority'] ?? null);

        $existing = NotificationTemplate::findOne(['key' => $key]);

        if ($existing) {
            if (!$existing->is_customized) {
                $existing->title = $title;
                $existing->content = $content;
                $existing->icon = $icon;
                $existing->layout = $layout;
                $existing->setVariables($variables);
                $existing->setComponents($components);
                $existing->setChannels($channels);
                $existing->priority = $priority;
            }
            $existing->setOriginalData([
                'title' => $title,
                'content' => $content,
                'icon' => $icon,
                'layout' => $layout,
                'components' => $components,
                'channels' => $channels,
            ]);
            $existing->save();
            $this->invalidateCache($key);

            return $existing;
        }

        $template = new NotificationTemplate();
        $template->key = $key;
        $template->module = $module;
        $template->title = $title;
        $template->content = $content;
        $template->icon = $icon;
        $template->layout = $layout;
        $template->setVariables($variables);
        $template->setComponents($components);
        $template->setChannels($channels);
        $template->priority = $priority;
        $template->setOriginalData([
            'title' => $title,
            'content' => $content,
            'icon' => $icon,
            'layout' => $layout,
            'components' => $components,
            'channels' => $channels,
        ]);

        $template->save();
        $this->invalidateCache($key);

        return $template;
    }

    /**
     * @var array<string, true>
     */
    protected static array $syncedThisRequest = [];

    /**
     * Register multiple templates from a provider.
     * Uses cache to avoid DB writes on every request.
     */
    public function registerFromProvider(NotificationTemplateProviderInterface $provider): void
    {
        $module = $provider->getModuleName();
        $templates = $provider->getNotificationTemplates();
        // Keyed by the template key set too: a provider that ships a new template
        // re-syncs at once instead of after the 24h marker expires.
        $cacheKey =
            'notification.provider.registered.' . md5($module . '|' . implode(',', array_column($templates, 'key')));

        if (isset(self::$syncedThisRequest[$cacheKey])) {
            return;
        }

        try {
            $registered = cache()->get($cacheKey);
            if ($registered === true) {
                self::$syncedThisRequest[$cacheKey] = true;

                return;
            }
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — cache is a fast path; the database answers.
        }

        $failed = false;
        foreach ($templates as $templateData) {
            try {
                $this->registerTemplate($templateData, $module);
            } catch (Throwable $e) {
                logs()->error(
                    'Failed to register template [' . $this->parser()->keyForLog($templateData) . ']: '
                        . $e->getMessage(),
                );
                $failed = true;
            }
        }

        if ($failed) {
            return;
        }

        try {
            cache()->set($cacheKey, true, 86400);
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — cache is a fast path; the database answers.
        }

        self::$syncedThisRequest[$cacheKey] = true;
    }

    /**
     * Templates a provider sends only to holders of a permission (`permission` in its definition).
     *
     * @return array<string, string> template key => permission
     */
    public function permissions(): array
    {
        $this->settle($this->admit(...));

        $out = [];
        foreach ($this->providers as $provider) {
            foreach ($provider->getNotificationTemplates() as $template) {
                if (is_string($template['permission'] ?? null)) {
                    $out[$template['key']] = $template['permission'];
                }
            }
        }

        return $out;
    }

    public function syncAllProviders(): void
    {
        $this->settle($this->admit(...));

        foreach ($this->providers as $provider) {
            $this->registerFromProvider($provider);
        }
    }

    public function update(NotificationTemplate $template, array $data): void
    {
        if (isset($data['title'])) {
            $template->title = $data['title'];
        }
        if (isset($data['content'])) {
            $template->content = $data['content'];
        }
        if (array_key_exists('icon', $data)) {
            $template->icon = $data['icon'];
        }
        if (isset($data['layout'])) {
            $template->layout = $data['layout'];
        }
        if (array_key_exists('components', $data)) {
            $template->setComponents($data['components']);
        }
        if (array_key_exists('channels', $data)) {
            $template->setChannels($data['channels']);
        }
        if (isset($data['is_enabled'])) {
            $template->is_enabled = (bool) $data['is_enabled'];
        }
        if (isset($data['priority'])) {
            $template->priority = (int) $data['priority'];
        }

        $template->is_customized = true;
        $template->save();

        $this->invalidateCache($template->key);
    }

    public function reset(NotificationTemplate $template): void
    {
        $template->resetToDefaults();
        $template->save();
        $this->invalidateCache($template->key);
    }

    public function toggle(NotificationTemplate $template): void
    {
        $template->is_enabled = !$template->is_enabled;
        $template->save();
        $this->invalidateCache($template->key);
    }

    public function delete(NotificationTemplate $template): void
    {
        $key = $template->key;
        $template->delete();
        $this->invalidateCache($key);
    }

    public function getComponentTypes(): array
    {
        return $this->catalog()->getComponentTypes();
    }

    public function getButtonActionTypes(): array
    {
        return $this->catalog()->getButtonActionTypes();
    }

    public function getLayoutTypes(): array
    {
        return $this->catalog()->getLayoutTypes();
    }

    public function getChannels(): array
    {
        return $this->catalog()->getChannels();
    }

    protected function getUserNotificationSetting(User $user): ?UserNotificationSetting
    {
        try {
            return UserNotificationSetting::findOne(['user_id' => $user->id]);
        } catch (Throwable) {
            return null;
        }
    }

    protected function invalidateCache(string $key): void
    {
        try {
            cache()->delete(self::CACHE_PREFIX . md5($key));
        } catch (Throwable $e) {
            logs()->warning($e);
        }
    }
}
