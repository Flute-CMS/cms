@php
    // Short channel label ("На сайте"), falling back to the full name in locales without it.
    $channelLabel = static function (string $key, array $info): string {
        $shortKey = 'profile.edit.notifications.channels.' . $key . '_short';
        $short = __($shortKey);

        return $short === $shortKey ? $info['name'] : $short;
    };

    $moduleLabel = static function (string $module): string {
        if ($module === 'core') {
            return __('profile.edit.notifications.core_module');
        }
        $own = __(strtolower($module) . '.notifications_group');
        if (is_string($own) && $own !== strtolower($module) . '.notifications_group') {
            return $own;
        }

        return \Flute\Admin\Packages\NotificationTemplates\Queries\NotificationTemplateListQuery::sourceLabel($module);
    };

    $templateTitle = static function ($template): string {
        $keyPart = str_contains($template->key, '.')
            ? substr($template->key, strpos($template->key, '.') + 1)
            : $template->key;

        $module = strtolower($template->module ?? 'core');
        $labelKey = $module === 'core'
            ? 'notification-templates.' . $keyPart . '.label'
            : $module . '.notifications.template_' . $keyPart;
        if (__($labelKey) !== $labelKey) {
            return __($labelKey);
        }

        return preg_replace('/\{\w+\}/', '…', transValue((string) $template->title));
    };

    $isTemplateChannelOn = static function ($template, string $channel) use ($templateSettings, $channelSettings): bool {
        return (bool) ($templateSettings[$template->key][$channel] ?? ($channelSettings[$channel] ?? true));
    };

    $templateParam = static fn ($template, string $channel): string
        => 'tpl_' . str_replace('.', '__', $template->key) . '_' . $channel;

    $singleChannel = count($availableChannels) === 1 ? array_key_first($availableChannels) : null;
@endphp

<div class="us-form" id="us-form-notifications">
    <section class="us-group" id="notification-channels-settings">
        <header class="us-group__head">
            <h3 class="us-group__title">
                {{ __('profile.edit.notifications.channels_title') }}
                @include('flute::partials.profile-tabs.edit.saved')
            </h3>
            <p class="us-group__desc">{{ __('profile.edit.notifications.channels_description') }}</p>
        </header>

        <x-wire.form surface="profile.edit" action="saveChannels">
            <div class="us-group__body">
                @foreach ($availableChannels as $channelKey => $channelInfo)
                    <div class="us-row">
                        <label class="us-row__label" for="us-channel-{{ $channelKey }}">
                            <span class="us-row__name">{{ $channelInfo['name'] }}</span>
                            <span class="us-row__hint">{{ $channelInfo['description'] }}</span>
                        </label>
                        @isset($channelInfo['telegram'])
                            {{-- These submit the forms after this wire form (forms cannot nest). --}}
                            @if ($channelInfo['telegram']['state'] !== 'linked')
                                <x-button type="tertiary" size="small" class="w-auto" submit form="us-tg-link">
                                    {{ __('profile.telegram.profile.connect') }}
                                </x-button>
                            @elseif ($channelInfo['telegram']['unlink'])
                                <x-button type="ghost" size="small" class="w-auto" submit form="us-tg-unlink">
                                    {{ __('profile.telegram.profile.disconnect') }}
                                </x-button>
                            @endif
                        @endisset
                        <x-fields.toggle name="channel_{{ $channelKey }}" id="us-channel-{{ $channelKey }}" size="sm"
                            :checked="$channelSettings[$channelKey] ?? true" data-autosave="channels" />
                    </div>
                @endforeach

                @if (!empty($locales))
                    <div class="us-row" data-autosave="channels">
                        <label class="us-row__label" for="us-locale">
                            <span class="us-row__name">{{ __('profile.edit.notifications.language') }}</span>
                            <span class="us-row__hint">{{ __('profile.edit.notifications.language_hint') }}</span>
                        </label>
                        <div class="us-row__control">
                            <x-fields.select name="locale" id="us-locale" :options="$locales" :icons="$localeFlags ?? []"
                                :value="(string) ($user->locale ?? '')" full-width />
                        </div>
                    </div>
                @endif

                @if (config('app.notifications_sound_enabled', true))
                    {{-- Saved by the notification runtime on change, not by this form. --}}
                    @php
                        $soundChoice = \Flute\Core\Database\Entities\UserNotificationSetting::soundAttributes((int) $user->id);
                    @endphp
                    <div class="us-row" id="notification-sound-settings">
                        <label class="us-row__label" for="notification-sound-profile-toggle">
                            <span class="us-row__name">{{ __('profile.edit.notifications.sound_label') }}</span>
                            <span class="us-row__hint">{{ __('profile.edit.notifications.sound_description') }}</span>
                        </label>
                        <x-fields.toggle name="notification_sound" id="notification-sound-profile-toggle" size="sm"
                            :checked="$soundChoice['sound'] !== 'false'" />
                    </div>
                    <div class="us-row" id="notification-mention-sound-settings">
                        <label class="us-row__label" for="notification-mention-sound-toggle">
                            <span class="us-row__name">{{ __('profile.edit.notifications.mention_sound_label') }}</span>
                            <span class="us-row__hint">{{ __('profile.edit.notifications.mention_sound_description') }}</span>
                        </label>
                        <x-fields.toggle name="mention_sound" id="notification-mention-sound-toggle" size="sm"
                            :checked="$soundChoice['mention_sound'] !== 'false'" />
                    </div>
                @endif
            </div>

            <button type="submit" id="autosave-channels" class="ns-autosave" tabindex="-1" aria-hidden="true">
                {{ __('def.save') }}
            </button>
        </x-wire.form>
        @isset($availableChannels['telegram'])
            <form id="us-tg-link" method="post" action="{{ url('/telegram/link') }}" target="_blank" hidden
                data-reload-on-return>
                @csrf
            </form>
            <form id="us-tg-unlink" method="post" action="{{ url('/telegram/unlink') }}" hidden>
                @csrf
            </form>
        @endisset
    </section>

    @if (!empty($groupedTemplates))
        <section class="us-group" id="notification-templates-settings">
            <header class="us-group__head">
                <h3 class="us-group__title">
                    {{ __('profile.edit.notifications.templates_title') }}
                    @include('flute::partials.profile-tabs.edit.saved')
                </h3>
                <p class="us-group__desc">{{ __('profile.edit.notifications.templates_description') }}</p>
            </header>

            <x-wire.form surface="profile.edit" action="saveTemplates">
                <div class="ns-matrix" style="--ns-cols: {{ count($availableChannels) }}">
                    @if ($singleChannel === null)
                        <div class="ns-matrix__head" aria-hidden="true">
                            <span>{{ __('profile.edit.shell.type_col') }}</span>
                            @foreach ($availableChannels as $channelKey => $channelInfo)
                                <span class="ns-matrix__col">{{ $channelLabel($channelKey, $channelInfo) }}</span>
                            @endforeach
                        </div>
                    @endif

                    @foreach ($groupedTemplates as $module => $templates)
                        @php
                            $rows = [];
                            foreach ($templates as $template) {
                                $channels = array_values(array_intersect(
                                    $template->getChannels() ?: ['inapp'],
                                    array_keys($availableChannels)
                                ));
                                if ($channels) {
                                    $rows[] = ['template' => $template, 'channels' => $channels];
                                }
                            }
                        @endphp
                        @continue(!$rows)

                        <div class="ns-matrix__group" role="group" aria-label="{{ $moduleLabel((string) $module) }}">
                            @if (count($groupedTemplates) > 1)
                                <div class="ns-matrix__group-title">{{ $moduleLabel((string) $module) }}</div>
                            @endif
                            @foreach ($rows as $row)
                                @php($rowTitle = $templateTitle($row['template']))
                                <div class="ns-matrix__row">
                                    <span class="ns-matrix__name">{{ $rowTitle }}</span>
                                    @foreach ($availableChannels as $channelKey => $channelInfo)
                                        <span class="ns-matrix__col">
                                            @if (in_array($channelKey, $row['channels'], true))
                                                <x-fields.toggle
                                                    name="{{ $templateParam($row['template'], $channelKey) }}" size="sm"
                                                    :checked="$isTemplateChannelOn($row['template'], $channelKey)"
                                                    aria-label="{{ $rowTitle }} — {{ $channelLabel($channelKey, $channelInfo) }}"
                                                    data-autosave="templates" />
                                            @else
                                                <span class="ns-matrix__na" aria-hidden="true">—</span>
                                            @endif
                                        </span>
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>

                <button type="submit" id="autosave-templates" class="ns-autosave" tabindex="-1" aria-hidden="true">
                    {{ __('def.save') }}
                </button>
            </x-wire.form>
        </section>
    @endif
</div>
