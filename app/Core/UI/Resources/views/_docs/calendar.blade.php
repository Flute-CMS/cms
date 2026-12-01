@php
    // Demo month matches the component's default seed.
    $demoMonth = '2026-07';
    $weekends = [];
    $cursor = new DateTimeImmutable($demoMonth . '-01');
    $end = $cursor->modify('last day of this month');
    for ($d = $cursor; $d <= $end; $d = $d->modify('+1 day')) {
        if (in_array($d->format('w'), ['0', '6'], true)) $weekends[] = $d->format('Y-m-d');
    }
    $booked = ['2026-07-08', '2026-07-15', '2026-07-16', '2026-07-22'];
@endphp
<p class="cd__lead">A month grid for selecting a single date, with a built-in year picker in the header, keyboard navigation and disabled / read-only / unavailable states.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:300px;max-width:100%"><x-calendar aria-label="Event date" /></div>
    </div>
<pre class="cd-code"><code>&lt;x-calendar aria-label="Event date" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Selected Value</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:300px;max-width:100%"><x-calendar selected="2026-07-14" aria-label="Event date" /></div>
    </div>
<pre class="cd-code"><code>&lt;x-calendar selected="2026-07-14" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Year Picker</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:300px;max-width:100%"><x-calendar aria-label="Event date" /></div>
    </div>
<pre class="cd-code"><code>&lt;x-calendar aria-label="Event date" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Min &amp; Max Dates</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:300px;max-width:100%"><x-calendar month="2026-07-01" min="2026-07-10" max="2026-07-24" aria-label="Appointment date" /></div>
        <p class="cd__hint" style="margin-top:10px">Select a date between 2026-07-10 and 2026-07-24</p>
    </div>
<pre class="cd-code"><code>&lt;x-calendar min="2026-07-10" max="2026-07-24" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Unavailable Dates</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:300px;max-width:100%"><x-calendar month="2026-07-01" :unavailable-dates="$weekends" aria-label="Appointment date" /></div>
        <p class="cd__hint" style="margin-top:10px">Weekends are unavailable</p>
    </div>
<pre class="cd-code"><code>&lt;x-calendar :unavailable-dates="$weekends" /&gt;
$weekends = ['2026-07-04', '2026-07-05', ...]</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Booking Calendar</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:300px;max-width:100%;display:flex;flex-direction:column;gap:14px;align-items:center">
            <x-calendar month="2026-07-01" :unavailable-dates="array_merge($weekends, $booked)" min="2026-07-06" aria-label="Booking date" />
            <x-button size="sm"><x-icon path="sl.linear.calendar-mark" /> Book a date</x-button>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-calendar :unavailable-dates="array_merge($weekends, $booked)" min="2026-07-06" /&gt;
&lt;x-button size="sm"&gt;&lt;x-icon path="sl.linear.calendar-mark" /&gt; Book a date&lt;/x-button&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:300px;max-width:100%"><x-calendar disabled selected="2026-07-14" aria-label="Event date" /></div>
        <p class="cd__hint" style="margin-top:10px">Calendar is disabled</p>
    </div>
<pre class="cd-code"><code>&lt;x-calendar disabled selected="2026-07-14" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Read Only</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:300px;max-width:100%"><x-calendar read-only selected="2026-07-14" aria-label="Event date" /></div>
        <p class="cd__hint" style="margin-top:10px">Calendar is read-only</p>
    </div>
<pre class="cd-code"><code>&lt;x-calendar read-only selected="2026-07-14" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Invalid</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:300px;max-width:100%"><x-calendar invalid selected="2026-07-14" aria-label="Event date" /></div>
    </div>
<pre class="cd-code"><code>&lt;x-calendar invalid selected="2026-07-14" /&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>selected</code></td><td><code>string</code> (Y-m-d)</td><td>—</td><td>Currently selected date</td></tr>
            <tr><td><code>month</code></td><td><code>string</code> (Y-m-d)</td><td><code>2026-07-01</code></td><td>Which month is displayed</td></tr>
            <tr><td><code>year</code></td><td><code>int</code></td><td>—</td><td>Force the displayed year</td></tr>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>''</code></td><td>Hidden input name for form submission</td></tr>
            <tr><td><code>min</code></td><td><code>string</code> (Y-m-d)</td><td>—</td><td>Earliest selectable date</td></tr>
            <tr><td><code>max</code></td><td><code>string</code> (Y-m-d)</td><td>—</td><td>Latest selectable date</td></tr>
            <tr><td><code>disabledDates</code></td><td><code>array</code></td><td><code>[]</code></td><td>Dates that cannot be selected</td></tr>
            <tr><td><code>unavailableDates</code></td><td><code>array</code></td><td><code>[]</code></td><td>Dates marked unavailable (struck-through, not selectable)</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Disable the whole calendar</td></tr>
            <tr><td><code>readOnly</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Show a value but block interaction</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Mark the calendar in an error state</td></tr>
            <tr><td><code>valuePrefix</code></td><td><code>string</code> (Y-m)</td><td>—</td><td>Prefix so <code>selected</code> can be just a day number</td></tr>
        </tbody>
    </table>
    <p class="cd__hint" style="margin-top:14px"><strong>Not yet supported</strong> (rendered as the nearest state above): multiple selection, controlled / focused-value live binding, locale-specific (international) calendars, per-cell event indicators, custom nav icons/styles, and multi-week/multi-month <code>visibleDuration</code>. Our grid is always a single 6-week month, which natively matches the reference "weeks in month" demo.</p>
</div>
