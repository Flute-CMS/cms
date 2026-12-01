@php
    $glyph = static fn ($one, string $fallback): string => $one instanceof \Flute\Core\Moderation\Contracts\HasIcon ? $one->icon() : $fallback;
    $busy = array_values(array_filter($sources, static fn ($one): bool => ($counts[$one->key()] ?? 0) > 0 || $one === $source));
    $idle = array_values(array_filter($sources, static fn ($one): bool => !in_array($one, $busy, true)));
@endphp
<nav class="staff__nav" aria-label="{{ __('staff.views.label') }}"
    hx-boost="true" hx-target="#staff" hx-select="#staff" hx-swap="morph:outerHTML">
    <form class="staff__find" method="get" action="{{ url('staff') }}" role="search">
        <x-search-field name="find" id="staff-find" :value="$find" fullWidth
            placeholder="{{ __('staff.player.placeholder') }}" aria-label="{{ __('staff.player.title') }}" />
    </form>

    <div class="staff__views">
        @if ($section === 'queue')
            @if ($sources !== [])
                <div class="staff__group">
                    @foreach ($busy as $one)
                        @include('flute::partials.staff.view', ['one' => $one, 'icon' => $glyph($one, 'sl.linear.inbox')])
                    @endforeach
                    @if ($busy === [])
                        <p class="staff__note staff__nav-note">@t('staff.inbox.empty_title')</p>
                    @endif
                </div>
                @if ($idle !== [])
                    <div class="staff__idle">
                        <x-disclosure :label="__('staff.views.idle', ['count' => count($idle)])">
                            <div class="staff__group">
                                @foreach ($idle as $one)
                                    @include('flute::partials.staff.view', ['one' => $one, 'icon' => $glyph($one, 'sl.linear.inbox')])
                                @endforeach
                            </div>
                        </x-disclosure>
                    </div>
                @endif
            @endif

            <div class="staff__group">
                <p class="staff__group-title">@t('staff.views.servers')</p>
                <a class="staff__view" href="{{ $to(['view' => 'online'], []) }}" @if ($view === 'online') aria-current="page" @endif>
                    <x-icon path="sl.linear.users-group-rounded" aria-hidden="true" />
                    <span class="staff__view-label">@t('staff.views.online')</span>
                    <span class="staff__count" data-staff-count=":online">{{ $online }}</span>
                </a>
            </div>
        @elseif ($section === 'list')
            <div class="staff__group">
                @foreach ($lists as $one)
                    <a class="staff__view" href="{{ $to(['view' => 'list', 'source' => $one->key()], []) }}"
                        @if ($one === $list) aria-current="page" @endif>
                        <x-icon :path="$glyph($one, 'sl.linear.list')" aria-hidden="true" />
                        <span class="staff__view-label">{{ __($one->label()) }}</span>
                    </a>
                @endforeach
            </div>
        @elseif ($section === 'work')
            <div class="staff__group">
                @if ($sources !== [])
                    <a class="staff__view" href="{{ $to(['view' => 'mine'], []) }}" data-staff-mine @if ($view === 'mine') aria-current="page" @endif>
                        <x-icon path="tb.outline.hand-grab" aria-hidden="true" />
                        <span class="staff__view-label">@t('staff.claim.view')</span>
                        <span class="staff__count" data-staff-count=":mine" @if ($working === 0) hidden @endif>{{ $working }}</span>
                    </a>
                @endif
                @foreach ($activities as $one)
                    <a class="staff__view" href="{{ $to(['view' => 'activity', 'source' => $one->key()], []) }}"
                        @if ($one === $activity) aria-current="page" @endif>
                        <x-icon :path="$glyph($one, 'sl.linear.history')" aria-hidden="true" />
                        <span class="staff__view-label">{{ count($activities) > 1 ? __($one->label()) : __('staff.views.activity') }}</span>
                    </a>
                @endforeach
            </div>
        @elseif ($section === 'team')
            <div class="staff__group">
                @foreach ($teams as $one)
                    <a class="staff__view" href="{{ $to(['view' => 'team', 'source' => $one->key()], []) }}"
                        @if ($one === $team) aria-current="page" @endif>
                        <x-icon :path="$glyph($one, 'sl.linear.users-group-two-rounded')" aria-hidden="true" />
                        <span class="staff__view-label">{{ count($teams) > 1 ? __($one->label()) : __('staff.team.view') }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    @if ($sources === [] && $section === 'queue')
        <p class="staff__note staff__nav-note">@t('staff.inbox.none_text')</p>
    @endif
</nav>
