<p class="cd__lead">An animated loading indicator that signals a pending or in-progress state.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage"><x-spinner /></div>
<pre class="cd-code"><code>&lt;x-spinner /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Colors</h2>
    <div class="cd-example__stage" style="gap:32px">
        <div style="display:flex;flex-direction:column;align-items:center;gap:8px"><x-spinner color="current" /><span style="font-size:12px;opacity:.6">Current</span></div>
        <div style="display:flex;flex-direction:column;align-items:center;gap:8px"><x-spinner color="accent" /><span style="font-size:12px;opacity:.6">Accent</span></div>
        <div style="display:flex;flex-direction:column;align-items:center;gap:8px"><x-spinner color="success" /><span style="font-size:12px;opacity:.6">Success</span></div>
        <div style="display:flex;flex-direction:column;align-items:center;gap:8px"><x-spinner color="warning" /><span style="font-size:12px;opacity:.6">Warning</span></div>
        <div style="display:flex;flex-direction:column;align-items:center;gap:8px"><x-spinner color="danger" /><span style="font-size:12px;opacity:.6">Danger</span></div>
    </div>
<pre class="cd-code"><code>&lt;x-spinner color="current" /&gt;
&lt;x-spinner color="accent" /&gt;
&lt;x-spinner color="success" /&gt;
&lt;x-spinner color="warning" /&gt;
&lt;x-spinner color="danger" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Sizes</h2>
    <div class="cd-example__stage" style="gap:32px">
        <div style="display:flex;flex-direction:column;align-items:center;gap:8px"><x-spinner size="sm" /><span style="font-size:12px;opacity:.6">Small</span></div>
        <div style="display:flex;flex-direction:column;align-items:center;gap:8px"><x-spinner size="md" /><span style="font-size:12px;opacity:.6">Medium</span></div>
        <div style="display:flex;flex-direction:column;align-items:center;gap:8px"><x-spinner size="lg" /><span style="font-size:12px;opacity:.6">Large</span></div>
        <div style="display:flex;flex-direction:column;align-items:center;gap:8px"><x-spinner size="xl" /><span style="font-size:12px;opacity:.6">Extra Large</span></div>
    </div>
<pre class="cd-code"><code>&lt;x-spinner size="sm" /&gt;
&lt;x-spinner size="md" /&gt;
&lt;x-spinner size="lg" /&gt;
&lt;x-spinner size="xl" /&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>size</code></td><td><code>sm | md | lg | xl</code></td><td><code>md</code></td><td>Diameter of the spinner</td></tr>
            <tr><td><code>color</code></td><td><code>current | accent | success | warning | danger</code></td><td>—</td><td>Tint of the ring; unset inherits the current text colour</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td><code>Loading</code></td><td>Accessible label announced to assistive tech</td></tr>
        </tbody>
    </table>
</div>
