<p class="cd__lead">A 2D color picker that lets users select saturation and lightness from a gradient area.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage"><x-color-area value="#7434FF" /></div>
<pre class="cd-code"><code>&lt;x-color-area value="#7434FF" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Dots</h2>
    <div class="cd-example__stage"><x-color-area show-dots value="#00AAFF" /></div>
<pre class="cd-code"><code>&lt;x-color-area show-dots value="#00AAFF" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Controlled</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:16px">
            <x-color-area value="#9B80FF" />
            <div style="display:flex;align-items:center;gap:12px">
                <x-color-swatch value="#9B80FF" size="md" />
                <p class="cd__lead" style="margin:0">Current color: <strong>#9B80FF</strong></p>
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-color-area value="#9B80FF" /&gt;
&lt;x-color-swatch value="#9B80FF" size="md" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Color Space &amp; Channels</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;align-items:center;gap:16px">
            <x-color-area value="#6394ED" />
            <div style="display:flex;align-items:center;gap:12px">
                <x-color-swatch value="#6394ED" size="md" shape="square" />
                <code>hsb(219, 58%, 93%)</code>
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-color-area value="#6394ED" /&gt;
&lt;x-color-swatch value="#6394ED" shape="square" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage"><x-color-area disabled value="#00AAFF" /></div>
<pre class="cd-code"><code>&lt;x-color-area disabled value="#00AAFF" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Read Only</h2>
    <div class="cd-example__stage"><x-color-area read-only value="#7434FF" /></div>
<pre class="cd-code"><code>&lt;x-color-area read-only value="#7434FF" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Invalid</h2>
    <div class="cd-example__stage"><x-color-area invalid value="#e11d48" /></div>
<pre class="cd-code"><code>&lt;x-color-area invalid value="#e11d48" /&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>value</code></td><td><code>string</code> (hex)</td><td><code>#ff0000</code></td><td>Current color; hue/saturation/lightness are derived from it</td></tr>
            <tr><td><code>hue</code></td><td><code>number</code></td><td>—</td><td>Override the derived hue (0–359)</td></tr>
            <tr><td><code>saturation</code></td><td><code>number</code></td><td>—</td><td>Override the derived saturation (0–100)</td></tr>
            <tr><td><code>lightness</code></td><td><code>number</code></td><td>—</td><td>Override the derived lightness (0–100)</td></tr>
            <tr><td><code>showDots</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Render the dotted grid overlay</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Disable interaction</td></tr>
            <tr><td><code>readOnly</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Prevent value changes</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Mark the field as invalid</td></tr>
            <tr><td><code>error</code></td><td><code>string</code></td><td>—</td><td>Error message; also marks the field invalid</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td><code>Color saturation and lightness</code></td><td>Accessible label</td></tr>
            <tr><td><code>name</code></td><td><code>string</code></td><td>—</td><td>Emits a hidden native color input for form submission</td></tr>
        </tbody>
    </table>
</div>
