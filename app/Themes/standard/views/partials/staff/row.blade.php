{{-- Compact two-line staff row: $title, $kind (what the record is, beside a player's name; coloured by $tone), $maker (the staff member who made it), $meta, $hint, $href (none = not selectable), $at or $aside, $due (past it the row says how long ago in place of its age),
     $state + $tone (the source's status: a chip in the colour of any tone but neutral), $face [name, src] (false = no person in a list of people, null = no faces),
     $claimer [name, src, mine], $noteKey (set only for a viewer who reads notes), $noteCount. --}}
@php
    $at ??= null;
    $aside ??= null;
    $href ??= null;
    $current ??= false;
    $due ??= null;
    $late = $due !== null && $due->getTimestamp() < time();
    // Past its term a row says by how much, in words; before it, how long the record has waited.
    $when = $late ? __('staff.due.was', ['when' => $due->format('d.m.Y H:i')]) : $at?->format('d.m.Y H:i');
    if ($aside === null && $at !== null) {
        $aside = $late
            ? __('staff.due.short', ['time' => \Flute\Core\Moderation\PlayerPanel::age(time() - $due->getTimestamp())])
            : (time() - $at->getTimestamp() < 60 ? __('staff.age.now') : \Flute\Core\Moderation\PlayerPanel::age(time() - $at->getTimestamp()));
    }
    $kind ??= null;
    $maker ??= null;
    $hint ??= null;
    $tone ??= 'neutral';
    $loud = $kind === null && !empty($state) && $tone !== 'neutral';
    // A record waiting on staff is the queue's normal state, not news: only danger and success keep their colour.
    $chip = $tone === 'warning' ? 'default' : $tone;
    $quiet = !empty($state) && !$loud ? __($state) : null;
    $said = array_filter(
        explode(' · ', (string) ($meta ?? '')),
        static fn (string $part): bool => $part !== '' && ($kind === null || mb_strtolower($part) !== mb_strtolower($kind)),
    );
    $tag = $href ? 'a' : 'div';
    $claimer ??= null;
    $check ??= null;
    $noteCount ??= 0;
    $noteKey ??= null;
@endphp
<li @class(['staff-rows__item', 'staff-rows__item--pick' => $check !== null])>
    @if ($check !== null)
        <span class="staff-row__check">
            <x-fields.checkbox name="pick" :value="$check['id']" :id="'staff-pick-' . $check['id']" data-staff-check="{{ $check['id'] }}"
                data-staff-bulk="{{ $check['actions'] }}" aria-label="{{ __('staff.bulk.pick', ['title' => $title]) }}" autocomplete="off" />
        </span>
    @endif
    <{{ $tag }} @class(['staff-row', 'staff-row--static' => !$href]) @if ($href) href="{{ $href }}" @endif
        @if ($href && empty($plain)) data-staff-row data-no-prefetch @if (empty($redraw)) hx-target="#staff-detail" hx-select="#staff-detail" @endif @endif
        @if ($href && !str_starts_with((string) $href, (string) url('staff'))) hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" hx-select="unset" @endif @if ($current) aria-current="true" @endif>
        @if (($face ?? null) !== null)
            <x-avatar size="sm" :src="$face ? $face['src'] : null" alt=""
                :fallback="$face ? mb_strtoupper(mb_substr($face['name'], 0, 1)) : '?'" />
        @endif
        <span class="staff-row__text">
            <span class="staff-row__line">
                @php($untitled = in_array(trim($title), ['', '—', '-'], true))
                <span @class(['staff-row__title', 'staff-row__title--none' => $untitled]) title="{{ $title }}">{{ $untitled ? __('staff.item.untitled') : $title }}</span>
                @if ($aside !== null && $aside !== '')
                    @if ($at !== null)
                        <time @class(['staff-row__aside', 'staff-row__aside--late' => $late]) datetime="{{ $at->format(DATE_ATOM) }}" title="{{ $when }}">{{ $aside }}
                        </time>
                    @else
                        <span class="staff-row__aside" @if (!empty($asideHint)) title="{{ $asideHint }}" aria-label="{{ $asideHint }}" @endif>{{ $aside }}</span>
                    @endif
                @endif
            </span>
            <span class="staff-row__line">
                @if ($kind !== null)
                    <x-chip :type="$tone === 'neutral' ? 'default' : $tone" :variant="$tone === 'neutral' ? 'secondary' : 'soft'" size="sm" class="staff-row__tag" title="{{ $kind }}"><span>{{ $kind }}</span></x-chip>
                @endif
                <span class="staff-row__meta" @if ($hint) title="{{ $hint }}" @endif>{{ implode(' · ', array_filter([...$said, $quiet])) }}</span>
                @if ($maker !== null)
                    <span class="staff-row__by" title="{{ __('staff.item.by') }}">
                        <x-icon path="sl.linear.shield-user" aria-hidden="true" /><span class="staff__sr">@t('staff.item.by')</span>{{ $maker }}
                    </span>
                @endif
                @if ($claimer !== null)
                    <span class="staff-row__claim" title="{{ $claimer['mine'] ? __('staff.claim.mine') : __('staff.claim.theirs', ['name' => $claimer['name']]) }}">
                        @if ($claimer['mine'])
                            <span>@t('staff.claim.you')</span>
                        @else
                            <x-avatar size="sm" :src="$claimer['src']" alt="" :fallback="mb_strtoupper(mb_substr($claimer['name'], 0, 1))" />
                            <span class="staff-row__claim-name">{{ \Illuminate\Support\Str::before($claimer['name'], ' ') }}</span>
                        @endif
                    </span>
                @endif
                @if ($noteKey !== null)
                    <span class="staff-row__notes" data-staff-noted="{{ $noteKey }}" title="{{ __('staff.tabs.notes') }}" @if ($noteCount === 0) hidden @endif>
                        <x-icon path="sl.linear.notes-minimalistic" aria-hidden="true" /><span class="staff__sr">@t('staff.tabs.notes')</span><span data-staff-noted-count>{{ $noteCount }}</span>
                    </span>
                @endif
                @if (!empty($urgent))
                    <x-chip type="danger" variant="soft" size="sm">@t('staff.urgent')</x-chip>
                @endif
                @if ($loud)
                    <x-chip :type="$chip" :variant="$chip === 'default' ? 'secondary' : 'soft'" size="sm" class="staff-row__tag" title="{{ __($state) }}"><span>{{ __($state) }}</span></x-chip>
                @endif
            </span>
        </span>
    </{{ $tag }}>
</li>
