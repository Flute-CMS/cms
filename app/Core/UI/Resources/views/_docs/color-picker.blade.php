<p class="cd__lead">A composable color picker that synchronizes a color value between a swatch trigger, an editable field, a saturation/brightness area and a hue slider.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage"><x-color-picker value="#0485F7" label="Pick a color" /></div>
<pre class="cd-code"><code>&lt;x-color-picker value="#0485F7" label="Pick a color" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Anatomy</h2>
    <div class="cd-example__stage"><x-color-picker value="#F43F5E" label="Brand Color" /></div>
<pre class="cd-code"><code>&lt;x-color-picker value="#F43F5E" label="Brand Color" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Value</h2>
    <div class="cd-example__stage">
        <x-color-picker value="#325578" label="Primary" />
        <x-color-picker value="#22c55e" label="Success" />
        <x-color-picker value="#eab308" label="Warning" />
    </div>
<pre class="cd-code"><code>&lt;x-color-picker value="#325578" label="Primary" /&gt;
&lt;x-color-picker value="#22c55e" label="Success" /&gt;
&lt;x-color-picker value="#eab308" label="Warning" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Form Field</h2>
    <div class="cd-example__stage"><x-color-picker name="brand_color" value="#8b5cf6" label="Accent" required /></div>
<pre class="cd-code"><code>&lt;x-color-picker name="brand_color" value="#8b5cf6" label="Accent" required /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage"><x-color-picker value="#3b82f6" label="Pick a color" disabled /></div>
<pre class="cd-code"><code>&lt;x-color-picker value="#3b82f6" label="Pick a color" disabled /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Read Only</h2>
    <div class="cd-example__stage"><x-color-picker value="#06b6d4" label="Locked color" read-only /></div>
<pre class="cd-code"><code>&lt;x-color-picker value="#06b6d4" label="Locked color" read-only /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Invalid</h2>
    <div class="cd-example__stage"><x-color-picker value="#ef4444" label="Pick a color" error="Please choose a lighter shade" /></div>
<pre class="cd-code"><code>&lt;x-color-picker value="#ef4444" label="Pick a color" error="Please choose a lighter shade" /&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>''</code></td><td>Form field name for the underlying color input</td></tr>
            <tr><td><code>value</code></td><td><code>string</code></td><td><code>#000000</code></td><td>Selected color as a 3- or 6-digit hex string</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td><code>Color</code></td><td>Label shown on the trigger and as the popover title</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Disable the picker entirely</td></tr>
            <tr><td><code>readOnly</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Show the value but prevent editing</td></tr>
            <tr><td><code>required</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Mark the field as required in a form</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Force the invalid visual state</td></tr>
            <tr><td><code>error</code></td><td><code>string | null</code></td><td><code>null</code></td><td>Error message; also triggers the invalid state</td></tr>
        </tbody>
    </table>
</div>
