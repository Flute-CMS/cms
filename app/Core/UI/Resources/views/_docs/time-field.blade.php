<p class="cd__lead">A field for entering a time value, with an optional label, description and validation state.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Basic</h2>
    <div class="cd-example__stage">
        <div style="width:256px"><x-time-field name="time" label="Time" /></div>
    </div>
<pre class="cd-code"><code>&lt;x-time-field name="time" label="Time" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Controlled</h2>
    <div class="cd-example__stage">
        <div style="width:256px"><x-time-field name="time" label="Time" value="14:30" description="Current value: 14:30" /></div>
    </div>
<pre class="cd-code"><code>&lt;x-time-field name="time" label="Time" value="14:30"
    description="Current value: 14:30" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Description</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:256px;display:flex;flex-direction:column;gap:16px">
            <x-time-field name="time" label="Start time" description="Enter the start time" />
            <x-time-field name="end-time" label="End time" description="Enter the end time" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-time-field name="time" label="Start time" description="Enter the start time" /&gt;
&lt;x-time-field name="end-time" label="End time" description="Enter the end time" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Required</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:256px;display:flex;flex-direction:column;gap:16px">
            <x-time-field name="time" label="Time" />
            <x-time-field name="appointment-time" label="Appointment time" description="Required field" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-time-field name="time" label="Time" /&gt;
&lt;x-time-field name="appointment-time" label="Appointment time" description="Required field" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:256px;display:flex;flex-direction:column;gap:16px">
            <x-time-field name="time" label="Time" value="14:30" disabled description="This time field is disabled" />
            <x-time-field name="time-empty" label="Time" disabled description="This time field is disabled" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-time-field name="time" label="Time" value="14:30" disabled
    description="This time field is disabled" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Invalid</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:256px;display:flex;flex-direction:column;gap:16px">
            <x-time-field name="time" label="Time" invalid description="Please enter a valid time" />
            <x-time-field name="invalid-time" label="Time" invalid description="Time must be within business hours" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-time-field name="time" label="Time" invalid description="Please enter a valid time" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Validation</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:256px;display:flex;flex-direction:column;gap:16px">
            <x-time-field name="time" label="Time" value="18:00" invalid description="Time must be between 9:00 AM and 5:00 PM" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-time-field name="time" label="Time" value="18:00" invalid
    description="Time must be between 9:00 AM and 5:00 PM" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">On Surface</h2>
    <div class="cd-example__stage" style="display:block">
        <x-surface variant="secondary" style="max-width:24rem;padding:24px;border-radius:1.5rem;display:flex;flex-direction:column;gap:16px">
            <x-time-field name="time" label="Time" description="Enter a time" />
            <x-time-field name="time-2" label="Appointment time" description="Enter a time for your appointment" />
        </x-surface>
    </div>
<pre class="cd-code"><code>&lt;x-surface variant="secondary"&gt;
    &lt;x-time-field name="time" label="Time" description="Enter a time" /&gt;
&lt;/x-surface&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Full Width</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:400px;max-width:100%;display:flex;flex-direction:column;gap:16px">
            <x-time-field name="time" label="Time" class="w-full" style="width:100%" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-time-field name="time" label="Time" style="width:100%" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Form Example</h2>
    <div class="cd-example__stage" style="display:block">
        <form style="width:280px;display:flex;flex-direction:column;gap:16px">
            <x-time-field name="time" label="Appointment time" invalid description="Enter a time between 9:00 AM and 5:00 PM" />
            <x-button submit block>Submit</x-button>
        </form>
    </div>
<pre class="cd-code"><code>&lt;form&gt;
    &lt;x-time-field name="time" label="Appointment time"
        description="Enter a time between 9:00 AM and 5:00 PM" /&gt;
    &lt;x-button submit block&gt;Submit&lt;/x-button&gt;
&lt;/form&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>''</code></td><td>Form field name of the native time input</td></tr>
            <tr><td><code>value</code></td><td><code>string</code></td><td><code>''</code></td><td>Time value in <code>HH:MM</code> format</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td>—</td><td>Text shown above the field</td></tr>
            <tr><td><code>description</code></td><td><code>string</code></td><td>—</td><td>Helper/description text below the field</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Marks the field as invalid</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the field is disabled</td></tr>
        </tbody>
    </table>
</div>
