<p class="cd__lead">A field for choosing a date, with an optional calendar popover for browsing months.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:288px;max-width:100%"><x-date-picker name="date" label="Date" /></div>
    </div>
<pre class="cd-code"><code>&lt;x-date-picker name="date" label="Date" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Calendar</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:288px;max-width:100%"><x-date-picker name="date" label="Event date" calendar /></div>
    </div>
<pre class="cd-code"><code>&lt;x-date-picker name="date" label="Event date" calendar /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Description</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:288px;max-width:100%"><x-date-picker name="date" label="Date" description="Choose a valid appointment date." calendar /></div>
    </div>
<pre class="cd-code"><code>&lt;x-date-picker name="date" label="Date"
    description="Choose a valid appointment date." calendar /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Controlled Value</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:288px;max-width:100%"><x-date-picker name="date" label="Date" value="2026-02-03" calendar /></div>
    </div>
<pre class="cd-code"><code>&lt;x-date-picker name="date" label="Date" value="2026-02-03" calendar /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:288px;max-width:100%"><x-date-picker name="date" label="Date" value="2026-02-03" description="This date picker is disabled." disabled calendar /></div>
    </div>
<pre class="cd-code"><code>&lt;x-date-picker name="date" label="Date" value="2026-02-03"
    description="This date picker is disabled." disabled calendar /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Read Only</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:288px;max-width:100%"><x-date-picker name="date" label="Date" value="2026-02-03" read-only calendar /></div>
    </div>
<pre class="cd-code"><code>&lt;x-date-picker name="date" label="Date" value="2026-02-03" read-only calendar /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Validation</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:288px;max-width:100%"><x-date-picker name="date" label="Appointment date" required invalid description="Date must be today or in the future." /></div>
    </div>
<pre class="cd-code"><code>&lt;x-date-picker name="date" label="Appointment date" required invalid
    description="Date must be today or in the future." /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Min &amp; Max Range</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:288px;max-width:100%"><x-date-picker name="date" label="Date within February" value="2026-02-14" min="2026-02-01" max="2026-02-28" calendar /></div>
    </div>
<pre class="cd-code"><code>&lt;x-date-picker name="date" label="Date within February" value="2026-02-14"
    min="2026-02-01" max="2026-02-28" calendar /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled Dates</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:288px;max-width:100%"><x-date-picker name="date" label="Event date" month="2026-02-01" :disabled-dates="['2026-02-10', '2026-02-11', '2026-02-12']" calendar /></div>
    </div>
<pre class="cd-code"><code>&lt;x-date-picker name="date" label="Event date" month="2026-02-01"
    :disabled-dates="['2026-02-10', '2026-02-11', '2026-02-12']" calendar /&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>''</code></td><td>Form field name</td></tr>
            <tr><td><code>value</code></td><td><code>string</code> (YYYY-MM-DD)</td><td><code>''</code></td><td>Selected date; ignored if not an ISO date</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td><code>null</code></td><td>Field label</td></tr>
            <tr><td><code>description</code></td><td><code>string</code></td><td><code>null</code></td><td>Helper text below the field</td></tr>
            <tr><td><code>calendar</code></td><td><code>boolean</code></td><td><code>true</code></td><td>Show the trigger button and calendar popover; <code>false</code> leaves typing only</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Mark the field invalid</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Disable the field</td></tr>
            <tr><td><code>readOnly</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Make the field read-only</td></tr>
            <tr><td><code>required</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Mark the field required</td></tr>
            <tr><td><code>min</code></td><td><code>string</code></td><td><code>null</code></td><td>Earliest selectable date</td></tr>
            <tr><td><code>max</code></td><td><code>string</code></td><td><code>null</code></td><td>Latest selectable date</td></tr>
            <tr><td><code>month</code></td><td><code>string</code></td><td><code>null</code></td><td>Month shown in the calendar popover</td></tr>
            <tr><td><code>selected</code></td><td><code>string</code></td><td><code>value</code></td><td>Highlighted date in the calendar</td></tr>
            <tr><td><code>disabledDates</code></td><td><code>array</code></td><td><code>[]</code></td><td>Dates that cannot be selected</td></tr>
            <tr><td><code>unavailableDates</code></td><td><code>array</code></td><td><code>[]</code></td><td>Dates marked unavailable in the calendar</td></tr>
        </tbody>
    </table>
</div>
