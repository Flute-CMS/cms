<p class="cd__lead">A slider for picking a color channel value along a gradient track.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Basic</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:320px;max-width:100%"><x-color-slider label="Hue" :value="0" /></div>
    </div>
<pre class="cd-code"><code>&lt;x-color-slider label="Hue" :value="0" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Channels</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:320px;max-width:100%;display:flex;flex-direction:column;gap:16px">
            <x-color-slider label="Hue" channel="hue" :value="0" />
            <x-color-slider label="Saturation" channel="saturation" :value="100" />
            <x-color-slider label="Lightness" channel="lightness" :value="50" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-color-slider label="Hue" channel="hue" :value="0" /&gt;
&lt;x-color-slider label="Saturation" channel="saturation" :value="100" /&gt;
&lt;x-color-slider label="Lightness" channel="lightness" :value="50" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">RGB Channels</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:320px;max-width:100%;display:flex;flex-direction:column;gap:16px">
            <x-color-slider label="Red" channel="red" :value="255" />
            <x-color-slider label="Green" channel="green" :value="100" />
            <x-color-slider label="Blue" channel="blue" :value="50" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-color-slider label="Red" channel="red" :value="255" /&gt;
&lt;x-color-slider label="Green" channel="green" :value="100" /&gt;
&lt;x-color-slider label="Blue" channel="blue" :value="50" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Alpha Channel</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:320px;max-width:100%"><x-color-slider label="Alpha" channel="alpha" :value="50" /></div>
    </div>
<pre class="cd-code"><code>&lt;x-color-slider label="Alpha" channel="alpha" :value="50" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Vertical</h2>
    <div class="cd-example__stage" style="height:192px;display:flex;gap:16px;align-items:stretch">
        <x-color-slider label="Hue" channel="hue" orientation="vertical" :value="0" />
        <x-color-slider label="Saturation" channel="saturation" orientation="vertical" :value="100" />
        <x-color-slider label="Lightness" channel="lightness" orientation="vertical" :value="50" />
    </div>
<pre class="cd-code"><code>&lt;x-color-slider label="Hue" channel="hue" orientation="vertical" :value="0" /&gt;
&lt;x-color-slider label="Saturation" channel="saturation" orientation="vertical" :value="100" /&gt;
&lt;x-color-slider label="Lightness" channel="lightness" orientation="vertical" :value="50" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:320px;max-width:100%"><x-color-slider label="Hue" :value="200" disabled /></div>
    </div>
<pre class="cd-code"><code>&lt;x-color-slider label="Hue" :value="200" disabled /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Read only</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:320px;max-width:100%"><x-color-slider label="Hue" :value="120" read-only /></div>
    </div>
<pre class="cd-code"><code>&lt;x-color-slider label="Hue" :value="120" read-only /&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>value</code></td><td><code>number</code></td><td><code>0</code></td><td>Current position on the track</td></tr>
            <tr><td><code>min</code></td><td><code>number</code></td><td><code>0</code></td><td>Minimum value</td></tr>
            <tr><td><code>max</code></td><td><code>number</code></td><td><code>360</code></td><td>Maximum value</td></tr>
            <tr><td><code>step</code></td><td><code>number</code></td><td><code>1</code></td><td>Increment between values</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td>—</td><td>Field label above the track</td></tr>
            <tr><td><code>channel</code></td><td><code>hue | saturation | lightness | red | green | blue | alpha</code></td><td><code>hue</code></td><td>Colour channel; picks the track gradient (and default range)</td></tr>
            <tr><td><code>color</code></td><td><code>string</code></td><td><code>#ff0000</code></td><td>Reference colour for saturation/lightness/rgb/alpha tracks</td></tr>
            <tr><td><code>orientation</code></td><td><code>horizontal | vertical</code></td><td><code>horizontal</code></td><td>Track direction</td></tr>
            <tr><td><code>name</code></td><td><code>string</code></td><td>—</td><td>Form field name (adds a native color input)</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the slider is disabled</td></tr>
            <tr><td><code>readOnly</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the slider is read-only</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Marks the field as invalid</td></tr>
            <tr><td><code>error</code></td><td><code>string</code></td><td>—</td><td>Error message shown below the field</td></tr>
        </tbody>
    </table>
</div>
