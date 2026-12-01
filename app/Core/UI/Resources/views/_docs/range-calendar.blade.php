<p class="cd__lead">A calendar that lets users select a contiguous range of dates by picking a start and an end day.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage"><x-range-calendar aria-label="Trip dates" /></div>
<pre class="cd-code"><code>&lt;x-range-calendar aria-label="Trip dates" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Default Value</h2>
    <div class="cd-example__stage"><x-range-calendar aria-label="Trip dates" start="2026-07-03" end="2026-07-12" /></div>
<pre class="cd-code"><code>&lt;x-range-calendar aria-label="Trip dates" start="2026-07-03" end="2026-07-12" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Min & Max Dates</h2>
    <div class="cd-example__stage" style="flex-direction:column;gap:12px">
        <x-range-calendar aria-label="Trip dates" month="2026-07-01" min="2026-07-10" max="2026-07-24" />
        <p class="cd__lead" style="margin:0">Select dates between the 10th and the 24th.</p>
    </div>
<pre class="cd-code"><code>&lt;x-range-calendar aria-label="Trip dates" min="2026-07-10" max="2026-07-24" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Unavailable Dates</h2>
    <div class="cd-example__stage" style="flex-direction:column;gap:12px">
        <x-range-calendar aria-label="Trip dates" month="2026-07-01" start="2026-07-16" end="2026-07-19"
            :unavailable-dates="['2026-07-08','2026-07-09','2026-07-10','2026-07-11','2026-07-22','2026-07-23']" />
        <p class="cd__lead" style="margin:0">Some days are unavailable.</p>
    </div>
<pre class="cd-code"><code>&lt;x-range-calendar aria-label="Trip dates"
    :unavailable-dates="['2026-07-08','2026-07-09','2026-07-10','2026-07-11']" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled Dates</h2>
    <div class="cd-example__stage"><x-range-calendar aria-label="Trip dates" month="2026-07-01"
        :disabled-dates="['2026-07-04','2026-07-05','2026-07-14','2026-07-15','2026-07-16']" /></div>
<pre class="cd-code"><code>&lt;x-range-calendar aria-label="Trip dates"
    :disabled-dates="['2026-07-04','2026-07-05','2026-07-14']" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage" style="flex-direction:column;gap:12px">
        <x-range-calendar aria-label="Trip dates" disabled />
        <p class="cd__lead" style="margin:0">Range calendar is disabled.</p>
    </div>
<pre class="cd-code"><code>&lt;x-range-calendar aria-label="Trip dates" disabled /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Read Only</h2>
    <div class="cd-example__stage" style="flex-direction:column;gap:12px">
        <x-range-calendar aria-label="Trip dates" read-only start="2026-07-08" end="2026-07-12" />
        <p class="cd__lead" style="margin:0">Range calendar is read-only.</p>
    </div>
<pre class="cd-code"><code>&lt;x-range-calendar aria-label="Trip dates" read-only start="2026-07-08" end="2026-07-12" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Invalid</h2>
    <div class="cd-example__stage" style="flex-direction:column;gap:12px">
        <x-range-calendar aria-label="Trip dates" invalid start="2026-07-06" end="2026-07-20" />
        <p class="cd__lead" style="margin:0;color:var(--flute-danger,#e5484d)">Maximum stay duration is 1 week.</p>
    </div>
<pre class="cd-code"><code>&lt;x-range-calendar aria-label="Trip dates" invalid start="2026-07-06" end="2026-07-20" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Multiple Months</h2>
    <div class="cd-example__stage" style="align-items:flex-start;gap:32px;flex-wrap:wrap">
        <x-range-calendar aria-label="Trip dates" month="2026-07-01" start="2026-07-24" end="2026-08-05" />
        <x-range-calendar aria-label="Trip dates" month="2026-08-01" start="2026-07-24" end="2026-08-05" />
    </div>
<pre class="cd-code"><code>&lt;x-range-calendar aria-label="Trip dates" month="2026-07-01" start="2026-07-24" end="2026-08-05" /&gt;
&lt;x-range-calendar aria-label="Trip dates" month="2026-08-01" start="2026-07-24" end="2026-08-05" /&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>start</code></td><td><code>string</code> (Y-m-d)</td><td>—</td><td>Selected range start date</td></tr>
            <tr><td><code>end</code></td><td><code>string</code> (Y-m-d)</td><td>—</td><td>Selected range end date</td></tr>
            <tr><td><code>month</code></td><td><code>string</code> (Y-m-d)</td><td><code>2026-07-01</code></td><td>Month to display when no value is set</td></tr>
            <tr><td><code>year</code></td><td><code>int</code></td><td>—</td><td>Force the displayed year</td></tr>
            <tr><td><code>min</code></td><td><code>string</code> (Y-m-d)</td><td>—</td><td>Earliest selectable date</td></tr>
            <tr><td><code>max</code></td><td><code>string</code> (Y-m-d)</td><td>—</td><td>Latest selectable date</td></tr>
            <tr><td><code>disabledDates</code></td><td><code>string[]</code></td><td><code>[]</code></td><td>Dates that cannot be selected</td></tr>
            <tr><td><code>unavailableDates</code></td><td><code>string[]</code></td><td><code>[]</code></td><td>Dates marked unavailable within the range</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Disable the whole calendar</td></tr>
            <tr><td><code>readOnly</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Show a value without allowing edits</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Mark the current selection invalid</td></tr>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>''</code></td><td>Form field name (submits <code>[start]</code>/<code>[end]</code>)</td></tr>
        </tbody>
    </table>
</div>
