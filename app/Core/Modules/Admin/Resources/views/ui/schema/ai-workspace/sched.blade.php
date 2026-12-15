        <div class="flute-aip__sched" data-ai-sched hidden>
            <div class="flute-aip__sched-inner">
                <header class="flute-aip__sched-head">
                    <h2>{{ __('admin.shell.ai.sched.title') }}</h2>
                    <p>{{ __('admin.shell.ai.sched.page_lead') }}</p>
                </header>

                <div class="flute-aip__sched-bar">
                    <div class="flute-aip__search flute-aip__sched-search">
                        <x-icon path="lu.search" />
                        <input type="text" data-ai-sched-search placeholder="{{ __('admin.shell.ai.sched.search') }}" autocomplete="off" spellcheck="false" aria-label="{{ __('admin.shell.ai.sched.search') }}">
                    </div>
                    <button type="button" class="flute-ui-button flute-ui-button--primary flute-ui-button--small" data-ai-suggest="{{ __('admin.shell.ai.sched.create_prompt') }}" @disabled(!$aiEnabled)>
                        <x-icon path="lu.plus" />
                        <span class="flute-ui-button__label">{{ __('admin.shell.ai.sched.create') }}</span>
                    </button>
                </div>

                <h3 class="flute-aip__sched-section">{{ __('admin.shell.ai.sched.yours') }}</h3>
                <div class="flute-aip__sched-list" data-ai-sched-list></div>
                <p class="flute-aip__sheet-empty" data-ai-sched-empty>{{ __('admin.shell.ai.sched.empty') }}</p>



                @if ($aiPresets !== [])
                <h3 class="flute-aip__sched-section">{{ __('admin.shell.ai.sched.ideas') }}</h3>
                <div class="flute-aip__sched-ideas">
                    @foreach ($aiPresets as $preset)
                        <button type="button" class="flute-aip__preset" data-ai-suggest="{{ $preset['prompt'] }}" @disabled(!$aiEnabled)>
                            <x-icon :path="$preset['icon']" />
                            <span class="flute-aip__preset-text">
                                <b>{{ $preset['title'] }} <em>{{ $preset['when'] }}</em></b>
                                <small>{{ $preset['prompt'] }}</small>
                            </span>
                        </button>
                    @endforeach
                </div>
                @endif

                <details class="flute-aip__sched-manual">
                    <summary>{{ __('admin.shell.ai.sched.manual') }}</summary>
                    <form class="flute-aip__sched-form" data-ai-sched-form>
                        <div class="flute-field flute-field--input">
                            <label class="flute-field__label" for="ai-sched-title">{{ __('admin.shell.ai.sched.field_title') }}</label>
                            <input
                                class="flute-field__control"
                                id="ai-sched-title"
                                type="text"
                                name="title"
                                maxlength="120"
                                autocomplete="off"
                                placeholder="{{ __('admin.shell.ai.sched.field_title_ph') }}"
                            >
                        </div>

                        <div class="flute-field flute-field--textarea">
                            <label class="flute-field__label" for="ai-sched-prompt">
                                {{ __('admin.shell.ai.sched.field_prompt') }}
                                <span class="flute-field__required" aria-hidden="true">*</span>
                            </label>
                            <textarea
                                class="flute-field__control"
                                id="ai-sched-prompt"
                                name="prompt"
                                rows="3"
                                maxlength="4000"
                                required
                                placeholder="{{ __('admin.shell.ai.sched.field_prompt_ph') }}"
                            ></textarea>
                        </div>

                        <div class="flute-aip__field-row">
                            <div class="flute-field flute-field--select">
                                <label class="flute-field__label" for="ai-sched-frequency">{{ __('admin.shell.ai.sched.field_freq') }}</label>
                                <div class="select-wrapper">
                                    <select class="flute-field__control select__field" id="ai-sched-frequency" name="frequency" data-select data-mode="static" data-searchable="false" data-positioning="dropdown" data-initial-value='"daily"'>
                                        <option value="hourly">{{ __('admin.shell.ai.sched.freq_hourly') }}</option>
                                        <option value="daily" selected>{{ __('admin.shell.ai.sched.freq_daily') }}</option>
                                        <option value="weekly">{{ __('admin.shell.ai.sched.freq_weekly') }}</option>
                                    </select>
                                </div>
                            </div>

                            <div class="flute-field flute-field--select" data-ai-sched-weekday hidden>
                                <label class="flute-field__label" for="ai-sched-weekday">{{ __('admin.shell.ai.sched.field_weekday') }}</label>
                                <div class="select-wrapper">
                                    <select class="flute-field__control select__field" id="ai-sched-weekday" name="weekday" data-select data-mode="static" data-searchable="false" data-positioning="dropdown" data-initial-value='"1"'>
                                        @foreach ([1 => 'mon', 2 => 'tue', 3 => 'wed', 4 => 'thu', 5 => 'fri', 6 => 'sat', 7 => 'sun'] as $dayNum => $dayKey)
                                        <option value="{{ $dayNum }}">{{ __('admin.shell.ai.sched.day_' . $dayKey) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div class="flute-field flute-field--input" data-ai-sched-at>
                                <label class="flute-field__label" for="ai-sched-at">{{ __('admin.shell.ai.sched.field_time') }}</label>
                                @include('admin::ui.schema.partials.date-control', ['mode' => 'time', 'id' => 'ai-sched-at', 'name' => 'at', 'value' => '09:00'])
                            </div>
                        </div>

                        <div class="flute-field flute-field--select">
                            <label class="flute-field__label" for="ai-sched-access">{{ __('admin.shell.ai.sched.field_access') }}</label>
                            <div class="select-wrapper">
                                <select class="flute-field__control select__field" id="ai-sched-access" name="access" data-select data-mode="static" data-searchable="false" data-positioning="dropdown" data-initial-value='"readonly"'>
                                    <option value="readonly" selected>{{ __('admin.shell.ai.sched.access_readonly') }}</option>
                                    <option value="full">{{ __('admin.shell.ai.sched.access_full') }}</option>
                                </select>
                            </div>
                            <small class="flute-field__help">{{ __('admin.shell.ai.sched.access_hint') }}</small>
                        </div>

                        <div class="flute-aip__sheet-actions">
                            <button type="submit" class="flute-ui-button flute-ui-button--primary">
                                <x-icon path="sl.linear.check-circle" />
                                <span class="flute-ui-button__label">{{ __('admin.shell.ai.sched.save') }}</span>
                            </button>
                            <button type="button" class="flute-ui-button flute-ui-button--ghost" data-ai-sched-cancel hidden>
                                <span class="flute-ui-button__label">{{ __('admin.shell.ai.sched.cancel') }}</span>
                            </button>
                            <span class="flute-aip__sched-error" data-ai-sched-error hidden></span>
                        </div>
                    </form>
                </details>
            </div>
        </div>
