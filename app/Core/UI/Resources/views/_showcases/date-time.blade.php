@switch($alias)

@case('calendar')
    @if($mode === 'preview')
        <x-calendar selected="2026-07-15"/>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Selected date</span><div class="cmp-states__stage"><x-calendar selected="2026-07-15"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Unselected (today marked)</span><div class="cmp-states__stage"><x-calendar month="2026-07-01"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Min / max bounds</span><div class="cmp-states__stage"><x-calendar month="2026-07-01" min="2026-07-08" max="2026-07-22" selected="2026-07-15"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Unavailable dates</span><div class="cmp-states__stage"><x-calendar month="2026-07-01" :unavailable-dates="['2026-07-10', '2026-07-11', '2026-07-12']"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Read only</span><div class="cmp-states__stage"><x-calendar selected="2026-07-15" read-only/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Invalid</span><div class="cmp-states__stage"><x-calendar selected="2026-07-15" invalid/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage"><x-calendar selected="2026-07-15" disabled/></div></div>
    @endif
    @break

@case('range-calendar')
    @if($mode === 'preview')
        <x-range-calendar start="2026-07-10" end="2026-07-18"/>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Selected range</span><div class="cmp-states__stage"><x-range-calendar start="2026-07-10" end="2026-07-18"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Start only (picking)</span><div class="cmp-states__stage"><x-range-calendar start="2026-07-14"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Empty</span><div class="cmp-states__stage"><x-range-calendar month="2026-07-01"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Min / max bounds</span><div class="cmp-states__stage"><x-range-calendar start="2026-07-12" end="2026-07-16" min="2026-07-08" max="2026-07-22"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Read only</span><div class="cmp-states__stage"><x-range-calendar start="2026-07-10" end="2026-07-18" read-only/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Invalid</span><div class="cmp-states__stage"><x-range-calendar start="2026-07-10" end="2026-07-18" invalid/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage"><x-range-calendar start="2026-07-10" end="2026-07-18" disabled/></div></div>
    @endif
    @break

@case('date-picker')
    @if($mode === 'preview')
        <x-date-picker value="2026-07-15" label="Event date"/>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage"><x-date-picker label="Event date"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">With value</span><div class="cmp-states__stage"><x-date-picker value="2026-07-15" label="Event date"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">With calendar popover</span><div class="cmp-states__stage"><x-date-picker value="2026-07-15" label="Pick a day" calendar/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">With description</span><div class="cmp-states__stage"><x-date-picker value="2026-07-15" label="Start" description="Choose the launch day"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Invalid</span><div class="cmp-states__stage"><x-date-picker value="2026-07-15" label="Event date" invalid/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Read only</span><div class="cmp-states__stage"><x-date-picker value="2026-07-15" label="Event date" read-only/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage"><x-date-picker value="2026-07-15" label="Event date" disabled/></div></div>
    @endif
    @break

@case('date-range-picker')
    @if($mode === 'preview')
        <x-date-range-picker start="2026-07-10" end="2026-07-18" label="Stay"/>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage"><x-date-range-picker label="Stay"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">With value</span><div class="cmp-states__stage"><x-date-range-picker start="2026-07-10" end="2026-07-18" label="Stay"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">With calendar popover</span><div class="cmp-states__stage"><x-date-range-picker start="2026-07-10" end="2026-07-18" label="Book" calendar/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">With description</span><div class="cmp-states__stage"><x-date-range-picker start="2026-07-10" end="2026-07-18" label="Stay" description="Check-in to check-out"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Invalid</span><div class="cmp-states__stage"><x-date-range-picker start="2026-07-10" end="2026-07-18" label="Stay" invalid/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Read only</span><div class="cmp-states__stage"><x-date-range-picker start="2026-07-10" end="2026-07-18" label="Stay" read-only/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage"><x-date-range-picker start="2026-07-10" end="2026-07-18" label="Stay" disabled/></div></div>
    @endif
    @break

@case('date-field')
    @if($mode === 'preview')
        <x-date-field value="2026-07-15" label="Date"/>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage"><x-date-field label="Date"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">With value</span><div class="cmp-states__stage"><x-date-field value="2026-07-15" label="Date"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">With description</span><div class="cmp-states__stage"><x-date-field value="2026-07-15" label="Date" description="Typed in the site's format"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Invalid</span><div class="cmp-states__stage"><x-date-field value="2026-07-15" label="Date" invalid/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage"><x-date-field value="2026-07-15" label="Date" disabled/></div></div>
    @endif
    @break

@case('time-field')
    @if($mode === 'preview')
        <x-time-field value="14:30" label="Time"/>
    @else
        <div class="cmp-states__row"><span class="cmp-states__label">Default</span><div class="cmp-states__stage"><x-time-field label="Time"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">With value</span><div class="cmp-states__stage"><x-time-field value="14:30" label="Time"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">With description</span><div class="cmp-states__stage"><x-time-field value="14:30" label="Time" description="24-hour clock"/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Invalid</span><div class="cmp-states__stage"><x-time-field value="14:30" label="Time" invalid/></div></div>
        <div class="cmp-states__row"><span class="cmp-states__label">Disabled</span><div class="cmp-states__stage"><x-time-field value="14:30" label="Time" disabled/></div></div>
    @endif
    @break

@default
    <span class="cmp-states__na">—</span>
@endswitch
