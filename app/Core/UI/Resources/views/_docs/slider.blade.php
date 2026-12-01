<p class="cd__lead">A slider allows a user to select a value within a range by dragging a thumb along a track.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage">
        <div style="width:100%;max-width:320px"><x-slider label="Volume" :value="30" /></div>
    </div>
<pre class="cd-code"><code>&lt;x-slider label="Volume" :value="30" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Vertical</h2>
    <div class="cd-example__stage">
        <div style="height:16rem;display:flex;align-items:center;justify-content:center">
            <x-slider label="Volume" :value="30" orientation="vertical" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-slider label="Volume" :value="30" orientation="vertical" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Range &amp; Step</h2>
    <div class="cd-example__stage">
        <div style="width:100%;max-width:320px"><x-slider label="Price" :value="500" :min="0" :max="1000" :step="50" /></div>
    </div>
<pre class="cd-code"><code>&lt;x-slider label="Price" :value="500" :min="0" :max="1000" :step="50" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage">
        <div style="width:100%;max-width:320px"><x-slider label="Volume" :value="30" disabled /></div>
    </div>
<pre class="cd-code"><code>&lt;x-slider label="Volume" :value="30" disabled /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Read Only</h2>
    <div class="cd-example__stage">
        <div style="width:100%;max-width:320px"><x-slider label="Brightness" :value="65" readOnly /></div>
    </div>
<pre class="cd-code"><code>&lt;x-slider label="Brightness" :value="65" readOnly /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Without Output</h2>
    <div class="cd-example__stage">
        <div style="width:100%;max-width:320px"><x-slider label="Volume" :value="40" :showOutput="false" /></div>
    </div>
<pre class="cd-code"><code>&lt;x-slider label="Volume" :value="40" :showOutput="false" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Invalid</h2>
    <div class="cd-example__stage">
        <div style="width:100%;max-width:320px"><x-slider name="level" label="Level" :value="90" :max="100" invalid error="Value is too high" /></div>
    </div>
<pre class="cd-code"><code>&lt;x-slider name="level" label="Level" :value="90" invalid error="Value is too high" /&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>''</code></td><td>Form field name submitted with the value</td></tr>
            <tr><td><code>value</code></td><td><code>number</code></td><td><code>0</code></td><td>Current value (clamped to min/max)</td></tr>
            <tr><td><code>min</code></td><td><code>number</code></td><td><code>0</code></td><td>Minimum selectable value</td></tr>
            <tr><td><code>max</code></td><td><code>number</code></td><td><code>100</code></td><td>Maximum selectable value</td></tr>
            <tr><td><code>step</code></td><td><code>number</code></td><td><code>1</code></td><td>Increment between values</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td><code>null</code></td><td>Label shown above the track</td></tr>
            <tr><td><code>orientation</code></td><td><code>horizontal | vertical</code></td><td><code>horizontal</code></td><td>Track direction</td></tr>
            <tr><td><code>showOutput</code></td><td><code>boolean</code></td><td><code>true</code></td><td>Render the live value output</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the slider is disabled</td></tr>
            <tr><td><code>readOnly</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Value cannot be changed (submits hidden input)</td></tr>
            <tr><td><code>required</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Marks the field as required</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Marks the field invalid</td></tr>
            <tr><td><code>error</code></td><td><code>string</code></td><td><code>null</code></td><td>Error message (also sets invalid)</td></tr>
            <tr><td><code>inputId</code></td><td><code>string</code></td><td>—</td><td>Explicit id for the native input</td></tr>
        </tbody>
    </table>
</div>
