<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Queries;

use Cycle\Database\Injection\Parameter;
use Flute\Admin\Packages\NotificationTemplates\Forms\NotificationTemplateForm;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Modules\Notifications\NotificationChannels;
use Flute\Core\Modules\Notifications\Services\NotificationTemplateService;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;

/** Read model for the notification-templates list; returns plain row arrays for the table. */
final class NotificationTemplateListQuery
{
    /** Sort allow-list: public column key => Cycle entity field. */
    private const SORT = [
        'key' => 'key',
        'module' => 'module',
        'priority' => 'priority',
    ];

    /**
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function paginate(TableState $state): array
    {
        if (( $state->filters()['status'] ?? '' ) === 'customized') {
            return $this->changedPage($state);
        }

        $total = $this->build($state)->count();

        $field = self::SORT[$state->sort() ?? ''] ?? 'module';
        $dir = strtoupper($state->direction()) === 'ASC' ? 'ASC' : 'DESC';

        $templates = $this
            ->build($state)
            ->orderBy($field, $dir)
            ->orderBy('priority', 'ASC')
            ->limit($state->perPage())
            ->offset($state->offset())
            ->fetchAll();

        $catalog = app(NotificationTemplateService::class)->getChannels();

        $rows = [];
        foreach ($templates as $template) {
            $rows[] = $this->toRow($template, $catalog);
        }

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * Whether an admin really rewrote the template: the flag alone is also set by
     * a save that changed nothing and by texts that still read as shipped.
     */
    public static function changed(NotificationTemplate $template): bool
    {
        if (!$template->is_customized) {
            return false;
        }

        $original = $template->getOriginalData();
        if ($original === []) {
            return true;
        }

        return (
            ( $original['icon'] ?? null ) !== $template->icon
            || ( $original['channels'] ?? [] ) != app(NotificationChannels::class)->of($template)
            || ( $original['components'] ?? [] ) != $template->getComponents()
            || self::textChanged((string) $template->title, $original['title'] ?? null)
            || self::textChanged((string) $template->content, $original['content'] ?? null)
        );
    }

    /** The name an admin knows the sender by: the site itself or the module. */
    public static function sourceLabel(?string $module): string
    {
        $module = (string) $module;
        if ($module === '' || $module === 'core') {
            return (string) __('admin-notifications.sources.core');
        }

        $info = self::sourceModule($module);
        if ($info !== null) {
            return $info->title();
        }

        $key = 'admin-notifications.sources.' . $module;
        $named = (string) __($key);

        return $named === $key ? ucfirst(str_replace('_', ' ', $module)) : $named;
    }

    /** The icon of the sender module's first menu entry; a bell for the site itself and a module without one. */
    public static function sourceIcon(?string $module): string
    {
        foreach (self::sourceModule((string) $module)->menu ?? [] as $item) {
            if (( $item['icon'] ?? null ) !== null) {
                return $item['icon'];
            }
        }

        return 'sl.linear.bell';
    }

    /** A template keeps its sender in lower case, words apart or not, sometimes without the first word (`example_thing` or `thing` for the module ExampleThing). */
    private static function sourceModule(string $module): ?ModuleInformation
    {
        if ($module === '' || $module === 'core') {
            return null;
        }

        $needle = strtolower(str_replace('_', '', $module));
        $close = [];
        foreach (app(ModuleManager::class)->getModules() as $info) {
            $own = strtolower($info->key);
            if ($own === $needle) {
                return $info;
            }
            if (str_ends_with($own, $needle)) {
                $close[] = $info;
            }
        }

        return count($close) === 1 ? $close[0] : null;
    }

    public static function changedCount(): int
    {
        $count = 0;
        foreach (rep(NotificationTemplate::class)->select()->where('is_customized', true)->fetchAll() as $template) {
            $count += $template instanceof NotificationTemplate && self::changed($template) ? 1 : 0;
        }

        return $count;
    }

    private static function textChanged(string $stored, mixed $original): bool
    {
        if (!is_string($original)) {
            return true;
        }
        if ($stored === $original) {
            return false;
        }

        $shipped = LocaleText::toMap($original);
        foreach (LocaleText::toMap($stored) as $locale => $text) {
            if (isset($shipped[$locale]) && $shipped[$locale] !== $text) {
                return true;
            }
        }

        return false;
    }

    /**
     * The "changed" view is decided per row, so it is cut in PHP (dozens of templates).
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    private function changedPage(TableState $state): array
    {
        $catalog = app(NotificationTemplateService::class)->getChannels();
        $rows = [];
        foreach ($this->build($state)->orderBy('module', 'ASC')->orderBy('priority', 'ASC')->fetchAll() as $template) {
            if ($template instanceof NotificationTemplate && self::changed($template)) {
                $rows[] = $this->toRow($template, $catalog);
            }
        }

        return ['rows' => array_slice($rows, $state->offset(), $state->perPage()), 'total' => count($rows)];
    }

    /** @return \Cycle\ORM\Select<NotificationTemplate> */
    private function build(TableState $state): \Cycle\ORM\Select
    {
        $select = rep(NotificationTemplate::class)->select();

        $q = trim($state->search());
        if ($q !== '') {
            $ids = self::matching($q);
            $select->where('id', 'in', new Parameter($ids === [] ? [0] : $ids));
        }

        $filters = $state->filters();

        $status = (string) ( $filters['status'] ?? '' );
        if ($status === 'active') {
            $select->where('is_enabled', true);
        } elseif ($status === 'inactive') {
            $select->where('is_enabled', false);
        } elseif ($status === 'customized') {
            $select->where('is_customized', true);
        }

        $module = (string) ( $filters['module'] ?? '' );
        if ($module === 'core') {
            // Core templates are stored either without a module or as the literal "core".
            $select->where(static function ($qb): void {
                $qb->where('module', null)->orWhere('module', 'core');
            });
        } elseif ($module !== '') {
            $select->where('module', $module);
        }

        return $select;
    }

    /**
     * A title is stored as a phrase key or a map of languages, so the words an admin reads are matched in PHP.
     *
     * @return list<int>
     */
    private static function matching(string $q): array
    {
        $ids = [];
        foreach (rep(NotificationTemplate::class)->select()->fetchAll() as $template) {
            $text = implode(' ', [
                $template->key,
                transValue((string) $template->title),
                strip_tags(transValue((string) $template->content)),
                self::sourceLabel($template->module),
            ]);
            if (mb_stripos($text, $q) !== false) {
                $ids[] = (int) $template->id;
            }
        }

        return $ids;
    }

    /**
     * @param array<string, array<string, mixed>> $catalog
     * @return array<string, mixed>
     */
    private function toRow(NotificationTemplate $template, array $catalog): array
    {
        $channels = [];
        foreach (app(NotificationChannels::class)->of($template) as $key) {
            $meta = $catalog[$key] ?? null;
            $channels[] = [
                'label' => is_array($meta) ? (string) ( $meta['name'] ?? $key ) : (string) $key,
                'icon' => is_array($meta) ? (string) ( $meta['icon'] ?? 'sl.linear.bell' ) : 'sl.linear.bell',
            ];
        }

        $href = (string) url('/admin/notification-templates/' . $template->id);

        return [
            'id' => $template->id,
            '_href' => $href,
            'url' => $href,
            'identity' => [
                'title' => NotificationTemplateForm::name((string) $template->title),
                'icon' => $template->icon,
            ],
            'key' => $template->key,
            'title' => $template->title,
            'module' => self::sourceLabel($template->module),
            'status' => [
                'enabled' => $template->is_enabled,
                'customized' => self::changed($template),
                'resettable' => $template->is_customized,
            ],
            'channels' => $channels,
        ];
    }
}
