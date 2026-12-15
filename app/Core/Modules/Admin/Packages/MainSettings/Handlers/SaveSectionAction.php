<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Handlers;

use Flute\Admin\Packages\MainSettings\Pages\SettingsPage;
use Flute\Admin\Packages\MainSettings\Services\MainSettingsAuditSupport;
use Flute\Admin\Packages\MainSettings\Services\Settings\LocalizationSection;
use Flute\Admin\Packages\MainSettings\Services\Settings\SecuritySection;
use Flute\Admin\Packages\MainSettings\Services\Settings\SeoSection;
use Flute\Admin\Packages\MainSettings\Services\Settings\StorageSection;
use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Form\Fields\Repeater;
use Flute\Admin\UI\Form\Fields\ValueList;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsPersister;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Core\Controllers\SitemapController;
use Flute\Core\Database\Entities\Page;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Services\FooterService;
use Flute\Core\Services\NavbarService;
use Throwable;

final class SaveSectionAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $sectionId = (string) $ctx->input('_section', '');
        $registry = app(SettingsRegistry::class);

        if ($sectionId === '' || $registry->section($sectionId) === null) {
            return ActionResult::make()->toast(__('admin-main-settings.messages.unknown_tab'), 'error');
        }

        if (!SettingsPage::canEditSection($ctx, $sectionId)) {
            return ActionResult::make()->toast(__('def.permission_denied'), 'error');
        }

        $definitions = $registry->definitionsFor($sectionId);
        $persister = new SettingsPersister();
        $auditSupport = new MainSettingsAuditSupport();

        [$posted, $refused] = self::typedNumbers($definitions, $ctx->all());
        $refused += $persister->refusedAddresses($definitions, $posted);
        $refused += self::refusedFormats($definitions, $posted);
        if ($refused !== []) {
            return ActionResult::make()->validationErrors($refused);
        }

        $missing = $persister->requiredMissing($definitions, $posted);
        if ($missing !== []) {
            return ActionResult::make()->validationErrors([
                '_form' => __('admin-main-settings.messages.required_missing') . implode(', ', $missing),
            ]);
        }

        [$definitions, $posted] = SecuritySection::fold($definitions, $posted);
        $times = $sectionId === 'security' ? SecuritySection::refusal($definitions, $posted) : [];
        if ($times !== []) {
            return ActionResult::make()->validationErrors($times);
        }

        $robotsLines = $sectionId === 'seo' ? SeoSection::refusal($posted) : [];
        if ($robotsLines !== []) {
            return ActionResult::make()->validationErrors($robotsLines);
        }

        $exposed = $sectionId === 'storage' ? StorageSection::refusal($definitions, $posted) : null;
        if ($exposed !== null) {
            return ActionResult::make()->validationErrors(['_form' => $exposed]);
        }

        $robots = trim((string) config('app.robots', ''));
        $before = $this->snapshotDefinitions($definitions);
        try {
            $persister->persist(...LocalizationSection::fold($definitions, $posted));
        } catch (Throwable $e) {
            logs()->warning($e);

            return ActionResult::make()->validationErrors([
                '_form' => __('admin-main-settings.messages.settings_save_error') . $e->getMessage(),
            ]);
        }
        $after = $this->snapshotDefinitions($definitions);
        $changed = $auditSupport->redactSensitiveKeys($auditSupport->changedKeys($before, $after));
        self::followRobots($robots, trim((string) config('app.robots', '')));

        self::invalidateSettingsCache();

        ( new AdminAuditRecorder() )->record('admin.settings.saved', 'settings', $sectionId, [
            'section' => $sectionId,
            'changed' => $changed,
        ]);

        return ActionResult::make()
            ->toast(__('admin-main-settings.messages.settings_saved_successfully'), 'success')
            ->markClean('settings-' . $sectionId . '-form')
            ->withDedicatedAudit();
    }

    /**
     * Numbers post as strings (a form) or as JSON values and are stored as numbers, so a save never changes the type
     * readers get. A number field outside its min/max props, or anything but a finite number in one, is refused
     * (a whole one when it steps by whole numbers); a list or repeater is refused whole
     * when one row breaks its props.
     *
     * @param list<SettingDefinition> $definitions
     * @param array<string, mixed> $posted
     * @return array{0: array<string, mixed>, 1: array<string, string>} the values, and what was refused by input name
     */
    public static function typedNumbers(array $definitions, array $posted): array
    {
        $refused = [];
        foreach ($definitions as $definition) {
            $input = $definition->inputBaseName();
            $value = $posted[$input] ?? null;
            if (in_array($definition->control, ['list', 'repeater'], true) && array_key_exists($input, $posted)) {
                [$list, $why] = $definition->control === 'list'
                    ? ValueList::parse($value, $definition->props)
                    : Repeater::parse($value, $definition->props);
                if ($why !== null) {
                    $refused[$input] = $why;
                } else {
                    $posted[$input] = $list;
                }

                continue;
            }
            $shape = self::refusedShape($definition, $posted);
            if ($shape !== null) {
                $refused[$input] = $shape;

                continue;
            }
            if ($definition->control === 'number') {
                // A `name[key]` input posts a map, left as posted (as `refusedShape()` leaves it).
                if (array_key_exists($input, $posted) && $definition->input === $input && !$definition->translatable) {
                    [$number, $why] = self::number($definition, $value);
                    if ($why !== null) {
                        $refused[$input] = $why;
                    } elseif ($number !== null) {
                        $posted[$input] = $number;
                    }
                }

                continue;
            }
            if (!is_string($value) || !is_numeric(trim($value))) {
                continue;
            }

            $integer = filter_var(trim($value), FILTER_VALIDATE_INT);
            if (
                $definition->control === 'select'
                && $integer !== false
                && !isset($definition->props['source'])
                && array_key_exists($integer, $definition->resolveOptions())
            ) {
                $posted[$input] = $integer;
            }
        }

        return [$posted, $refused];
    }

    /**
     * One reading for a form post (text) and a JSON one (numbers): an int, a float or a numeric string, finite, whole
     * when the field steps by whole numbers, then held within min/max. Null with no refusal: left empty.
     *
     * @return array{0: int|float|null, 1: ?string}
     */
    private static function number(SettingDefinition $definition, mixed $value): array
    {
        $attribute = ['attribute' => __($definition->label)];
        if (is_string($value)) {
            $value = trim($value);
            if ($value === '') {
                return [null, null];
            }
            $value = is_numeric($value) ? (float) $value : null;
        }
        if (!is_int($value) && !is_float($value) || !is_finite((float) $value)) {
            return [null, (string) __('validator.numeric', $attribute)];
        }

        $whole = is_float($value) && floor($value) === $value && abs($value) < PHP_INT_MAX;
        if (is_float($value) && is_int($definition->props['step'] ?? null) && !$whole) {
            return [null, (string) __('validator.integer', $attribute)];
        }
        $number = $whole ? (int) $value : $value;

        $min = $definition->props['min'] ?? null;
        $max = $definition->props['max'] ?? null;
        if (is_numeric($min) && $number < (float) $min) {
            return [null, (string) __('validator.at_least', ['min' => $min])];
        }
        if (is_numeric($max) && $number > (float) $max) {
            return [null, (string) __('validator.at_most', ['max' => $max])];
        }

        return [$number, null];
    }

    /**
     * A field holding one value posted as a list, or a multiple choice posted as one value: refused, never coerced,
     * so the value checked is the value stored.
     *
     * @param array<string, mixed> $posted
     */
    private static function refusedShape(SettingDefinition $definition, array $posted): ?string
    {
        $input = $definition->inputBaseName();
        // `name[key]` inputs post a map by design; tags post their text as typed.
        if (
            !array_key_exists($input, $posted)
            || $definition->translatable
            || $definition->control === 'tags'
            || $definition->input !== $input
        ) {
            return null;
        }

        $multi = in_array($definition->control, ['multiselect', 'chips'], true);
        if ($multi === is_array($posted[$input])) {
            return null;
        }

        $attribute = ['attribute' => $definition->label !== '' ? __($definition->label) : $input];

        return (string) match (true) {
            $multi => __('validator.array', $attribute),
            $definition->control === 'number' => __('validator.numeric', $attribute),
            default => __('validator.string', $attribute),
        };
    }

    /**
     * @param list<SettingDefinition> $definitions
     * @return array<string, scalar|null>
     */
    private function snapshotDefinitions(array $definitions): array
    {
        $snapshot = [];

        foreach ($definitions as $definition) {
            $value = $definition->translatable ? LocaleText::configMap($definition->key) : config($definition->key);

            if (is_array($value)) {
                $encoded = json_encode($value);
                $snapshot[$definition->inputBaseName()] = $encoded === false ? null : $encoded;
            } elseif ($value === null || is_scalar($value)) {
                $snapshot[$definition->inputBaseName()] = $value;
            } else {
                $snapshot[$definition->inputBaseName()] = null;
            }
        }

        return $snapshot;
    }

    /**
     * URL and e-mail inputs posted with a value that is not one, and text that breaks its `pattern` prop
     * (an unanchored expression, as in HTML).
     *
     * @param list<SettingDefinition> $definitions
     * @param array<string, mixed> $posted
     * @return array<string, string> message by input name
     */
    public static function refusedFormats(array $definitions, array $posted): array
    {
        $refused = [];
        foreach ($definitions as $definition) {
            $input = $definition->inputBaseName();
            $value = $posted[$input] ?? null;
            if (!is_string($value) || trim($value) === '') {
                continue;
            }

            $value = trim($value);
            $pattern = $definition->props['pattern'] ?? null;
            if (is_string($pattern) && preg_match('~^(?:' . $pattern . ')$~Du', $value) !== 1) {
                $patternMessage = $definition->props['patternMessage'] ?? null;
                $refused[$input] = is_string($patternMessage)
                    ? (string) __($patternMessage)
                    : (string) __('validator.regex', [
                        'attribute' => $definition->label !== '' ? __($definition->label) : $input,
                    ]);
            }
            if (!in_array($definition->control, ['url', 'email'], true)) {
                continue;
            }

            $valid = $definition->control === 'email'
                ? filter_var($value, FILTER_VALIDATE_EMAIL) !== false
                : filter_var($value, FILTER_VALIDATE_URL) !== false
                && in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true);
            if (!$valid) {
                $refused[$input] = (string) __('validator.' . $definition->control, [
                    'attribute' => $definition->label !== '' ? __($definition->label) : $input,
                ]);
            }
        }

        return $refused;
    }

    /** Pages that carried the site's old robots value follow it to the new one. */
    private static function followRobots(string $before, string $after): void
    {
        if ($before === '' || $after === '' || $before === $after) {
            return;
        }

        foreach (Page::findAll(['robots' => $before]) as $page) {
            $page->robots = $after;
            $page->save();
        }
    }

    /** What a settings save leaves stale: the layout, menu, footer and the anonymous page cache. */
    public static function invalidateSettingsCache(): void
    {
        try {
            cache()->deleteImmediately('flute.global.layout');
            cache()->deleteByTag(NavbarService::CACHE_TAG);
            cache()->deleteByTag(FooterService::CACHE_TAG);
            // Anonymous full-page cache (performance mode) still holds the old footer/title/SEO.
            \Flute\Core\Kernel\PageCacheStore::flush();
            cache()->delete(SitemapController::CACHE_KEY);
        } catch (Throwable $e) {
            logs()->warning($e);
        }
    }
}
