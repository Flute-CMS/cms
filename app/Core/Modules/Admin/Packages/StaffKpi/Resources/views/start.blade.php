<section class="staff-kpi-start" data-staff-kpi-start>
    @if ($templates !== [])
        <h2 class="staff-kpi-start__title">{{ __('staff_kpi.admin.start.templates') }}</h2>
        <div class="staff-kpi-start__templates">
            @foreach ($templates as $key => $template)
                <button type="button" class="staff-kpi-template" data-flute-surface-open="{{ $surface }}" data-surface-params='@json(['type' => 'modal', 'template' => $key])'>
                    <x-icon :path="$template['icon']" aria-hidden="true" />
                    <span class="staff-kpi-template__name">{{ __('staff_kpi.admin.templates.' . $key) }}</span>
                    <span class="staff-kpi-template__text">{{ $template['text'] }}</span>
                </button>
            @endforeach
            <button type="button" class="staff-kpi-template staff-kpi-template--own" data-flute-surface-open="{{ $surface }}" data-surface-params='@json(['type' => 'modal'])'>
                <x-icon path="tb.outline.plus" aria-hidden="true" />
                <span class="staff-kpi-template__name">{{ __('staff_kpi.admin.templates.own') }}</span>
                <span class="staff-kpi-template__text">{{ __('staff_kpi.admin.templates.own_text') }}</span>
            </button>
        </div>
    @endif
    <details class="flute-disclosure" @if ($templates === []) open @endif>
        <summary class="flute-disclosure__summary">
            <x-icon path="sl.linear.alt-arrow-right" class="flute-disclosure__chevron" />
            <span>{{ __('staff_kpi.admin.start.title') }}</span>
        </summary>
        <div class="flute-disclosure__body">
            <ol class="staff-kpi-start__steps">
                <li class="staff-kpi-start__step">
                    <span class="staff-kpi-start__n">1</span>
                    <h3>{{ __('staff_kpi.admin.start.who') }}</h3>
                    <p>{{ __('staff_kpi.admin.start.who_text', ['n' => $staff]) }}</p>
                    <div class="staff-kpi-start__chips">
                        @foreach ($groups as $label => $n)
                            <span class="staff-kpi-chip">{{ $label }}<b>{{ $n }}</b></span>
                        @endforeach
                    </div>
                    @if ($settingsUrl)<a class="staff-kpi-start__link" href="{{ $settingsUrl }}">{{ __('staff_kpi.admin.start.who_link') }}</a>@endif
                </li>
                <li class="staff-kpi-start__step">
                    <span class="staff-kpi-start__n">2</span>
                    <h3>{{ __('staff_kpi.admin.start.what') }}</h3>
                    <p>{{ __('staff_kpi.admin.start.what_text') }}</p>
                    <div class="staff-kpi-start__chips">
                        @foreach ($metrics as $metric)
                            <span class="staff-kpi-chip" @if (!$metric['on']) data-off data-tooltip="{{ __('staff_kpi.admin.start.metric_off') }}" tabindex="0" @endif>{{ $metric['label'] }}</span>
                        @endforeach
                    </div>
                </li>
                <li class="staff-kpi-start__step">
                    <span class="staff-kpi-start__n">3</span>
                    <h3>{{ __('staff_kpi.admin.start.end') }}</h3>
                    <p>{{ __('staff_kpi.admin.start.end_text_' . ($weekly ? 'week' : 'month')) }}</p>
                </li>
            </ol>
        </div>
    </details>
</section>
