<p class="cd__lead">A field for entering a date, backed by a native date input with an accessible label and optional description.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage">
        <div style="width:256px;max-width:100%">
            <x-date-field name="date" label="Date" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-date-field name="date" label="Date" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Value</h2>
    <div class="cd-example__stage">
        <div style="width:256px;max-width:100%">
            <x-date-field name="date-value" label="Date" value="2025-02-03" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-date-field name="date" label="Date" value="2025-02-03" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Description</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:256px;max-width:100%;display:flex;flex-direction:column;gap:16px">
            <x-date-field name="birth-date" label="Birth date" description="Enter your date of birth" />
            <x-date-field name="appointment-date" label="Appointment date" description="Enter a date for your appointment" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-date-field name="birth-date" label="Birth date" description="Enter your date of birth" /&gt;
&lt;x-date-field name="appointment-date" label="Appointment date" description="Enter a date for your appointment" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Required</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:256px;max-width:100%;display:flex;flex-direction:column;gap:16px">
            <x-date-field name="required-date" label="Date" description="Required field" />
            <x-date-field name="start-date" label="Start date" description="Required field" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-date-field name="date" label="Date" description="Required field" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:256px;max-width:100%;display:flex;flex-direction:column;gap:16px">
            <x-date-field name="disabled-date" label="Date" value="2025-02-03" description="This date field is disabled" disabled />
            <x-date-field name="disabled-empty" label="Date" description="This date field is disabled" disabled />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-date-field name="date" label="Date" value="2025-02-03" description="This date field is disabled" disabled /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Invalid</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:256px;max-width:100%;display:flex;flex-direction:column;gap:16px">
            <x-date-field name="invalid-date" label="Date" description="Please enter a valid date" invalid />
            <x-date-field name="invalid-future" label="Date" description="Date must be in the future" invalid />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-date-field name="date" label="Date" description="Please enter a valid date" invalid /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">On Surface</h2>
    <div class="cd-example__stage">
        <x-surface variant="secondary" style="width:100%;max-width:24rem;display:flex;flex-direction:column;gap:16px;border-radius:24px;padding:24px">
            <x-date-field name="surface-date" label="Date" description="Enter a date" />
            <x-date-field name="surface-appointment" label="Appointment date" description="Enter a date for your appointment" />
        </x-surface>
    </div>
<pre class="cd-code"><code>&lt;x-surface variant="secondary"&gt;
    &lt;x-date-field name="date" label="Date" description="Enter a date" /&gt;
&lt;/x-surface&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>''</code></td><td>Form field name of the underlying input</td></tr>
            <tr><td><code>value</code></td><td><code>string</code></td><td><code>''</code></td><td>Initial value in <code>YYYY-MM-DD</code> format</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td><code>null</code></td><td>Label rendered above the field</td></tr>
            <tr><td><code>description</code></td><td><code>string</code></td><td><code>null</code></td><td>Helper text rendered below the field</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Marks the field as invalid</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the field is disabled</td></tr>
        </tbody>
    </table>
</div>
