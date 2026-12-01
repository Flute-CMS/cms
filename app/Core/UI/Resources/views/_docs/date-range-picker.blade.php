@php
    $start = date('Y-m-d');
    $end = date('Y-m-d', strtotime('+4 days'));
    $weekEnd = date('Y-m-d', strtotime('+7 days'));
@endphp
<p class="cd__lead">A paired date field with two inputs (start and end) and an optional range-calendar popover for picking a booking or trip period.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage" style="display:block">
        <x-date-range-picker name="trip" label="Trip dates" calendar style="width:20rem;max-width:100%" />
    </div>
<pre class="cd-code"><code>&lt;x-date-range-picker name="trip" label="Trip dates" calendar /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Controlled Value</h2>
    <div class="cd-example__stage" style="display:block">
        <x-date-range-picker name="trip2" label="Trip dates" calendar
            start="{{ $start }}" end="{{ $end }}"
            description="Current value: {{ $start }} → {{ $end }}"
            style="width:20rem;max-width:100%" />
    </div>
<pre class="cd-code"><code>&lt;x-date-range-picker name="trip" label="Trip dates" calendar
    start="{{ $start }}" end="{{ $end }}"
    description="Current value: {{ $start }} → {{ $end }}" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage" style="display:block">
        <x-date-range-picker name="trip3" label="Trip dates" calendar disabled
            start="{{ $start }}" end="{{ $end }}"
            description="This date range picker is disabled."
            style="width:20rem;max-width:100%" />
    </div>
<pre class="cd-code"><code>&lt;x-date-range-picker name="trip" label="Trip dates" calendar disabled
    start="{{ $start }}" end="{{ $end }}"
    description="This date range picker is disabled." /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Read Only</h2>
    <div class="cd-example__stage" style="display:block">
        <x-date-range-picker name="trip4" label="Trip dates" read-only
            start="{{ $start }}" end="{{ $end }}"
            style="width:20rem;max-width:100%" />
    </div>
<pre class="cd-code"><code>&lt;x-date-range-picker name="trip" label="Trip dates" read-only
    start="{{ $start }}" end="{{ $end }}" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Validation</h2>
    <div class="cd-example__stage" style="display:block">
        <x-date-range-picker name="booking" label="Booking period" calendar required invalid
            min="{{ $start }}"
            description="Select a valid range starting today or later."
            style="width:20rem;max-width:100%" />
    </div>
<pre class="cd-code"><code>&lt;x-date-range-picker name="booking" label="Booking period" calendar required invalid
    min="{{ $start }}"
    description="Select a valid range starting today or later." /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Min / Max Range</h2>
    <div class="cd-example__stage" style="display:block">
        <x-date-range-picker name="stay" label="Stay window"
            min="{{ $start }}" max="{{ $weekEnd }}"
            description="Only dates within the next week are selectable."
            style="width:20rem;max-width:100%" />
    </div>
<pre class="cd-code"><code>&lt;x-date-range-picker name="stay" label="Stay window"
    min="{{ $start }}" max="{{ $weekEnd }}"
    description="Only dates within the next week are selectable." /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Inputs Only</h2>
    <div class="cd-example__stage" style="display:block">
        <x-date-range-picker name="range" label="Date range"
            start="{{ $start }}" end="{{ $end }}"
            style="width:20rem;max-width:100%" />
    </div>
<pre class="cd-code"><code>&lt;x-date-range-picker name="range" label="Date range"
    start="{{ $start }}" end="{{ $end }}" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">International Calendar</h2>
    <div class="cd-example__stage" style="display:block">
        <x-date-range-picker name="trip5" label="Trip dates" calendar
            start="{{ $start }}" end="{{ $weekEnd }}"
            style="width:20rem;max-width:100%" />
    </div>
<pre class="cd-code"><code>&lt;x-date-range-picker name="trip" label="Trip dates" calendar
    start="{{ $start }}" end="{{ $weekEnd }}" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Custom Indicator</h2>
    <div class="cd-example__stage" style="display:block">
        <x-date-range-picker name="trip6" label="Trip dates" calendar
            description="The trigger renders a built-in calendar indicator."
            style="width:20rem;max-width:100%" />
    </div>
<pre class="cd-code"><code>&lt;x-date-range-picker name="trip" label="Trip dates" calendar
    description="The trigger renders a built-in calendar indicator." /&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>''</code></td><td>Base field name; posts as <code>name[start]</code> / <code>name[end]</code></td></tr>
            <tr><td><code>start</code></td><td><code>string</code></td><td><code>''</code></td><td>Start date value (<code>YYYY-MM-DD</code>)</td></tr>
            <tr><td><code>end</code></td><td><code>string</code></td><td><code>''</code></td><td>End date value (<code>YYYY-MM-DD</code>)</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td><code>null</code></td><td>Field label rendered above the inputs</td></tr>
            <tr><td><code>description</code></td><td><code>string</code></td><td><code>null</code></td><td>Helper / error text below the inputs</td></tr>
            <tr><td><code>calendar</code></td><td><code>boolean</code></td><td><code>true</code></td><td>Render a trigger button + range-calendar popover</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Mark the field invalid (<code>aria-invalid</code>)</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Disable both inputs and the trigger</td></tr>
            <tr><td><code>readOnly</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Make the inputs read-only</td></tr>
            <tr><td><code>required</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Require both inputs</td></tr>
            <tr><td><code>min</code></td><td><code>string</code></td><td><code>null</code></td><td>Earliest selectable date</td></tr>
            <tr><td><code>max</code></td><td><code>string</code></td><td><code>null</code></td><td>Latest selectable date</td></tr>
            <tr><td><code>month</code></td><td><code>string</code></td><td><code>null</code></td><td>Initial month shown in the calendar</td></tr>
            <tr><td><code>disabledDates</code></td><td><code>array</code></td><td><code>[]</code></td><td>Dates disabled in the calendar</td></tr>
            <tr><td><code>unavailableDates</code></td><td><code>array</code></td><td><code>[]</code></td><td>Dates marked unavailable in the calendar</td></tr>
        </tbody>
    </table>
</div>
