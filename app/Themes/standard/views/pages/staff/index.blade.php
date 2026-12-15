@extends('flute::layouts.app')

@section('title')
    {{ __('staff.title') }}
@endsection

@section('robots', 'noindex, follow')

@push('content')
    @php
        $waiting = array_sum($counts);
        $late = array_sum($overdue);
        $picked = $selected !== null && !$implicit || $standalone && $panel !== null || $gone;
        $section = match ($view) {
            'list' => 'list',
            'mine', 'activity' => 'work',
            'team' => 'team',
            default => 'queue',
        };
        $sections = array_filter([
            'queue' => $to(['view' => $sources === [] ? 'online' : 'queue'], []),
            'list' => $lists === [] ? null : $to(['view' => 'list'], []),
            'work' => $sources === [] && $activities === [] ? null
                : $to(['view' => $sources !== [] ? 'mine' : 'activity'], []),
            'team' => $teams === [] ? null : $to(['view' => 'team'], []),
        ]);
        $detailed = $selected !== null || $panel !== null || $gone;
        $stats = [
            ':waiting' => ['staff.stats.total', $waiting, null],
            ':overdue' => ['staff.stats.overdue', $late, null],
            ':mine' => ['staff.stats.mine', $working, $to(['view' => 'mine'], [])],
        ];
    @endphp
    <div class="container">
        <div id="staff" @class(['staff', 'staff--picked' => $picked]) data-staff data-noprogress data-float-free
            data-copied="{{ __('staff.player.copied') }}"
            data-staff-pulse="{{ url('staff/pulse') }}" data-staff-pulse-every="{{ (int) config('moderation.poll_seconds', 45) }}"
            data-staff-source="{{ ($source ?? $list)?->key() }}" data-staff-known="{{ $source ? ($counts[$source->key()] ?? 0) : '' }}">
            <header class="staff__head">
                <h1 class="staff__title">@t('staff.title')</h1>
                @if ($sources !== [])
                    <p class="staff__stats">
                        @foreach ($stats as $key => [$label, $value, $href])
                            <{{ $href ? 'a' : 'span' }} @class(['staff__stat', 'staff__stat--late' => $key === ':overdue'])
                                data-staff-stat @if ($href) href="{{ $href }}" hx-boost="true" hx-target="#staff" hx-select="#staff" hx-swap="morph:outerHTML" @endif
                                @if ($value === 0) hidden @endif>
                                @t($label) <span class="staff__stat-value" data-staff-count="{{ $key }}">{{ $value }}</span>
                            </{{ $href ? 'a' : 'span' }}>
                        @endforeach
                        <span class="staff__stat staff__stat--calm" data-staff-calm @if ($waiting > 0) hidden @endif>@t('staff.inbox.empty_title')</span>
                    </p>
                @endif
                <nav class="staff__head-links" aria-label="{{ __('staff.links_label') }}">
                    @if (user()->can('admin'))
                        <a class="staff__head-link" href="{{ url('admin/inbox') }}"><x-icon path="sl.linear.arrow-left" />@t('staff.back_to_admin')</a>
                    @endif
                    <a class="staff__head-link" href="{{ \Flute\Admin\UI\Onboarding\Docs::url('users/inbox') }}" target="_blank" rel="noopener noreferrer"><x-icon path="sl.linear.book" />@t('staff.help')</a>
                </nav>
                @if ($deskActions !== [])
                    <div class="staff__head-actions">
                        <x-quick-actions surface="moderation.desk" :actions="$deskActions" :params="[]" lead size="md" />
                    </div>
                @endif
            </header>

            @if (count($sections) > 1)
                <x-tabs name="staff-sections" variant="segment" class="staff__sections" aria-label="{{ __('staff.sections.label') }}">
                    <x-slot:headings>
                        @foreach ($sections as $key => $href)
                            <x-tab-heading name="staff-section-{{ $key }}" :active="$view !== 'search' && $section === $key" :url="$href"
                                :label="e(__('staff.sections.' . $key))"
                                hx-get="{{ $href }}" hx-target="#staff" hx-select="#staff" hx-swap="morph:outerHTML" hx-push-url="{{ $href }}" hx-disinherit="*" data-no-prefetch />
                        @endforeach
                    </x-slot:headings>
                </x-tabs>
            @endif

            <div @class(['staff__desk', 'staff__desk--wide' => !$detailed])>
                @include('flute::partials.staff.nav')

                <section class="staff__list" data-staff-region="list"
                    hx-boost="true" hx-target="#staff" hx-select="#staff" hx-swap="morph:outerHTML">
                    @include('flute::partials.staff.list')
                </section>

                @if ($detailed)
                    @include('flute::pages.staff.panel')
                @endif
            </div>

            <template data-staff-skeleton>
                <div class="staff__bar"></div>
                <div class="staff__panel-body" aria-hidden="true">
                    <x-skeleton width="62%" height="22px" radius="100px" />
                    <x-skeleton width="38%" height="12px" radius="100px" />
                    <x-skeleton width="100%" height="64px" />
                    <x-skeleton width="100%" height="132px" />
                </div>
            </template>
            <template data-staff-failed>
                <div class="staff__bar"></div>
                <div class="staff__panel-body" role="alert">
                    <div class="staff__empty staff__blank">
                        <p class="staff__empty-title">@t('staff.failed.title')</p>
                        <p class="staff__note">@t('staff.failed.text')</p>
                        <x-button type="secondary" size="small" data-staff-retry>@t('staff.peek.retry')</x-button>
                    </div>
                </div>
            </template>
        </div>
    </div>
    @at(tt('assets/scripts/pages/staff.js'))
    @at(tt('assets/scripts/pages/staff-live.js'))
@endpush
