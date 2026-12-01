<p class="cd__lead">A visual preview of a color value with accessibility support.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage">
        <x-color-swatch value="#0485F7" label="Blue" />
        <x-color-swatch value="#EF4444" label="Red" />
        <x-color-swatch value="#F59E0B" label="Amber" />
        <x-color-swatch value="#10B981" label="Green" />
        <x-color-swatch value="#D946EF" label="Fuchsia" />
    </div>
<pre class="cd-code"><code>&lt;x-color-swatch value="#0485F7" label="Blue" /&gt;
&lt;x-color-swatch value="#EF4444" label="Red" /&gt;
&lt;x-color-swatch value="#F59E0B" label="Amber" /&gt;
&lt;x-color-swatch value="#10B981" label="Green" /&gt;
&lt;x-color-swatch value="#D946EF" label="Fuchsia" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Sizes</h2>
    <div class="cd-example__stage" style="align-items:center">
        <x-color-swatch value="#0485F7" size="xs" />
        <x-color-swatch value="#EF4444" size="sm" />
        <x-color-swatch value="#F59E0B" size="md" />
        <x-color-swatch value="#10B981" size="lg" />
        <x-color-swatch value="#D946EF" size="xl" />
    </div>
<pre class="cd-code"><code>&lt;x-color-swatch value="#0485F7" size="xs" /&gt;
&lt;x-color-swatch value="#EF4444" size="sm" /&gt;
&lt;x-color-swatch value="#F59E0B" size="md" /&gt;
&lt;x-color-swatch value="#10B981" size="lg" /&gt;
&lt;x-color-swatch value="#D946EF" size="xl" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Shapes</h2>
    <div class="cd-example__stage" style="align-items:center">
        <x-color-swatch value="#0485F7" shape="circle" size="lg" />
        <x-color-swatch value="#0485F7" shape="square" size="lg" />
    </div>
<pre class="cd-code"><code>&lt;x-color-swatch value="#0485F7" shape="circle" /&gt;
&lt;x-color-swatch value="#0485F7" shape="square" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Transparency</h2>
    <div class="cd-example__stage" style="align-items:center">
        <span style="opacity:1"><x-color-swatch value="#0485F7" label="100% opacity" /></span>
        <span style="opacity:.75"><x-color-swatch value="#0485F7" label="75% opacity" /></span>
        <span style="opacity:.5"><x-color-swatch value="#0485F7" label="50% opacity" /></span>
        <span style="opacity:.25"><x-color-swatch value="#0485F7" label="25% opacity" /></span>
        <span style="opacity:0"><x-color-swatch value="#0485F7" label="0% opacity" /></span>
    </div>
<pre class="cd-code"><code>&lt;x-color-swatch value="#0485F7" label="100% opacity" /&gt;
&lt;x-color-swatch value="#0485F7" label="50% opacity" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Custom Styles</h2>
    <div class="cd-example__stage" style="display:block">
        <span class="cd-muted" style="display:block;margin-bottom:8px">Glow Effect</span>
        <div style="display:flex;align-items:center;gap:16px">
            @foreach(['#0485F7','#EF4444','#F59E0B','#10B981','#D946EF'] as $c)
                <span style="border-radius:999px;box-shadow:0 0 20px 2px {{ $c }}"><x-color-swatch :value="$c" size="xl" /></span>
            @endforeach
        </div>
    </div>
<pre class="cd-code"><code>&#64;foreach($colors as $c)
    &lt;span style="box-shadow:0 0 20px 2px &#123;&#123; $c &#125;&#125;"&gt;
        &lt;x-color-swatch :value="$c" size="xl" /&gt;
    &lt;/span&gt;
&#64;endforeach</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Accessibility</h2>
    <p class="cd-muted">Use <code>label</code> to provide an accessible name describing how the color is used.</p>
    <div class="cd-example__stage">
        <x-color-swatch value="#0485F7" label="Ocean Blue — primary brand color" />
        <x-color-swatch value="#EF4444" label="Coral Red — error state color" />
        <x-color-swatch value="#F59E0B" label="Sunset Orange — warning color" />
    </div>
<pre class="cd-code"><code>&lt;x-color-swatch value="#0485F7" label="Ocean Blue — primary brand color" /&gt;
&lt;x-color-swatch value="#EF4444" label="Coral Red — error state color" /&gt;
&lt;x-color-swatch value="#F59E0B" label="Sunset Orange — warning color" /&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>value</code></td><td><code>string</code></td><td><code>#000000</code></td><td>Hex color to display (3- or 6-digit; falls back to black)</td></tr>
            <tr><td><code>shape</code></td><td><code>circle | square</code></td><td><code>circle</code></td><td>Shape of the swatch</td></tr>
            <tr><td><code>size</code></td><td><code>xs | sm | md | lg | xl</code></td><td><code>md</code></td><td>Size of the swatch</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td>—</td><td>Accessible name (renders <code>role="img"</code> + <code>aria-label</code>)</td></tr>
        </tbody>
    </table>
</div>
