<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Services\Settings;

use DateTimeZone;
use Flute\Admin\Packages\Translations\Handlers\OpenLanguages;
use Flute\Admin\Packages\Translations\Support\TranslationRows;
use Flute\Admin\UI\Onboarding\OnboardingState;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsAction;
use Flute\Admin\UI\Settings\SettingsSection;
use Flute\Core\Localization\Languages;
use Flute\Core\Localization\LocaleText;

final class LocalizationSection extends SectionProvider
{
    protected function sectionId(): string
    {
        return 'localization';
    }

    protected function section(): SettingsSection
    {
        return $this
            ->makeSection('sl.linear.global', 16)
            ->navGroup(self::N . 'site')
            ->action(
                new SettingsAction(
                    'languages',
                    'admin-translations.languages.title',
                    'admin-translations.languages.add',
                    OpenLanguages::class,
                    'admin-translations.languages.settings_help',
                    elevated: false,
                ),
            )
            ->notice(static function (): ?Component {
                if (!OnboardingState::hintOpen('settings-translations')) {
                    return null;
                }
                $count = TranslationRows::untranslatedCount();
                if ($count === 0) {
                    return null;
                }

                return Component::make('hint', 'settings-localization-translations')
                    ->props([
                        'key' => 'settings-translations',
                        'title' => 'admin-main-settings.notices.translations_title',
                        'text' => __('admin-main-settings.notices.translations_text', [':count' => $count]),
                        'icon' => 'sl.linear.global',
                    ])
                    ->children([
                        Component::make('button', 'settings-localization-translations-open')->props([
                            'label' => 'admin-main-settings.notices.translations_action',
                            'variant' => 'secondary',
                            'href' => (string) url('/admin/translations'),
                        ]),
                    ]);
            });
    }

    protected function definitions(): array
    {
        [$all, $available] = $this->languages();

        $localeOptions = [];
        $localeMeta = [];
        foreach ($available !== [] ? $available : $all as $code) {
            $code = (string) $code;
            $label = (string) __('langs.' . $code);
            $localeOptions[$code] = $label;

            $safeLabel = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
            $flagUrl = LocaleText::flag($code);
            if ($flagUrl !== null) {
                // Inline size — native select must not blow SVG flags to full width
                $img =
                    '<img class="flute-sel__option-img fs__option-image" src="'
                    . htmlspecialchars($flagUrl, ENT_QUOTES, 'UTF-8')
                    . '" alt="" width="18" height="18" style="width:18px;height:18px;object-fit:cover;border-radius:3px;flex:0 0 auto" />';
                $localeMeta[$code] = ['image' => $flagUrl, 'itemHtml' => $img . '<span>' . $safeLabel . '</span>'];
            } else {
                $localeMeta[$code] = ['itemHtml' => '<span>' . $safeLabel . '</span>'];
            }
        }

        $definitions = [
            $this
                ->defG('lang.locale')
                ->input('locale')
                ->group(self::G . 'language')
                ->control('select')
                ->options($localeOptions)
                ->props(['optionsMeta' => $localeMeta])
                ->required()
                ->label(self::L . 'locale')
                ->placeholder(self::P . 'locale'),
            $this
                ->defG('app.timezone')
                ->group(self::G . 'language')
                ->control('select')
                ->required()
                ->default('UTC')
                ->options(self::timezones(...))
                ->label(self::L . 'timezone')
                ->help(self::H . 'timezone'),
        ];

        foreach ($all as $code) {
            $code = (string) $code;
            $definitions[] = $this
                ->defG('lang.available')
                ->input('available[' . $code . ']')
                ->group(self::G . 'languages')
                ->control('switch')
                ->label('langs.' . $code)
                ->value(in_array($code, $available, true));
        }

        return $definitions;
    }

    /**
     * The language switches post `available[<code>]` and are stored as one list. Without them in the request the list
     * stays as stored; with every switch off the site keeps English (or its first language), and a default language
     * left off the list moves to the first one on it.
     *
     * @param list<SettingDefinition> $definitions
     * @param array<string, mixed> $posted
     * @return array{0: list<SettingDefinition>, 1: array<string, mixed>} what to persist and the payload for it
     */
    public static function fold(array $definitions, array $posted): array
    {
        $rest = array_values(array_filter(
            $definitions,
            static fn(SettingDefinition $d): bool => $d->key !== 'lang.available',
        ));
        if (count($rest) === count($definitions) || !array_key_exists('available', $posted)) {
            return [$rest, $posted];
        }

        $rest = array_values(array_filter($rest, static fn(SettingDefinition $d): bool => $d->key !== 'lang.locale'));

        $all = Languages::all();
        $fallback = in_array('en', $all, true) ? 'en' : $all[0] ?? 'en';
        $known = $all ?: array_map('strval', (array) config('lang.available', [])) ?: ['en'];
        $available = self::switchedOnLocales($posted['available'], $known) ?: [$fallback];
        $locale = $posted['locale'] ?? config('lang.locale');

        $posted['available'] = array_values(array_unique($available));
        $posted['locale'] = in_array($locale, $posted['available'], true) ? $locale : $posted['available'][0];
        // Checked above against the languages the site ships, so stored as they are.
        $rest[] = SettingDefinition::make('lang.available')->input('available')->control('tags');
        $rest[] = SettingDefinition::make('lang.locale')->input('locale');

        return [$rest, $posted];
    }

    /**
     * Languages switched on in the posted `available[<code>]` map; a code the site does not ship is dropped.
     *
     * @param array<mixed> $known
     * @return list<string>
     */
    public static function switchedOnLocales(mixed $posted, array $known): array
    {
        $locales = [];
        foreach (is_array($posted) ? $posted : [] as $code => $on) {
            if (in_array((string) $code, $known, true) && filter_var($on, FILTER_VALIDATE_BOOLEAN)) {
                $locales[] = (string) $code;
            }
        }

        return $locales;
    }

    /** @return array{0: list<string>, 1: list<string>} */
    private function languages(): array
    {
        $all = Languages::all();
        $available = (array) config('lang.available', []);

        if ($all === []) {
            $all = $available !== [] ? $available : ['en'];
        }

        return [array_values($all), array_values($available)];
    }

    /**
     * "Москва (UTC+03:00) · Europe/Moscow": the city in the admin's language, so it is found by typing it.
     *
     * @return array<string, string>
     */
    private static function timezones(): array
    {
        $now = new \DateTimeImmutable('now');
        $locale = (string) app()->getLang();
        $options = [];
        foreach (DateTimeZone::listIdentifiers() as $id) {
            $offset = 'UTC' . $now->setTimezone(new DateTimeZone($id))->format('P');
            // ICU joins a country and its city with a hyphen ("Конго - Браззавиль").
            $city = class_exists(\IntlTimeZone::class)
                ? (string) \IntlTimeZone::createTimeZone($id)->getDisplayName(
                    false,
                    \IntlTimeZone::DISPLAY_GENERIC_LOCATION,
                    $locale,
                )
                : '';
            $city = str_replace(' - ', ', ', $city);
            $options[$id] =
                $id === 'UTC' || $city === '' ? $id . ' (' . $offset . ')' : $city . ' (' . $offset . ') · ' . $id;
        }

        return $options;
    }
}
