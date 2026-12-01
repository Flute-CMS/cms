<p class="cd__lead">A semantic typography primitive for headings, body copy, and inline code.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:36rem;display:flex;flex-direction:column;gap:16px">
            <x-typography variant="h1">Build better interfaces</x-typography>
            <x-typography variant="h2">Typography that stays semantic</x-typography>
            <x-typography variant="h3">Composable by default</x-typography>
            <x-typography variant="h4">Small heading</x-typography>
            <x-typography>Semantic typography types with tag polymorphism, built on a single Blade primitive.</x-typography>
            <x-typography variant="body-sm" color="muted">Smaller muted body copy for secondary descriptions.</x-typography>
            <x-typography variant="code">composer require flute/ui</x-typography>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-typography variant="h1"&gt;Build better interfaces&lt;/x-typography&gt;
&lt;x-typography variant="h2"&gt;Typography that stays semantic&lt;/x-typography&gt;
&lt;x-typography&gt;Semantic body copy on a single primitive.&lt;/x-typography&gt;
&lt;x-typography variant="body-sm" color="muted"&gt;Smaller muted body copy.&lt;/x-typography&gt;
&lt;x-typography variant="code"&gt;composer require flute/ui&lt;/x-typography&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Type Scale</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:100%;display:flex;flex-direction:column;gap:20px">
            <div style="display:grid;grid-template-columns:160px 1fr;align-items:center;gap:32px">
                <x-typography variant="body-sm" color="muted">h1</x-typography>
                <x-typography variant="h1">Build better interfaces</x-typography>
            </div>
            <div style="display:grid;grid-template-columns:160px 1fr;align-items:center;gap:32px">
                <x-typography variant="body-sm" color="muted">h2</x-typography>
                <x-typography variant="h2">Built for the intelligence age</x-typography>
            </div>
            <div style="display:grid;grid-template-columns:160px 1fr;align-items:center;gap:32px">
                <x-typography variant="body-sm" color="muted">h3</x-typography>
                <x-typography variant="h3">Pricing on your terms</x-typography>
            </div>
            <div style="display:grid;grid-template-columns:160px 1fr;align-items:center;gap:32px">
                <x-typography variant="body-sm" color="muted">h4</x-typography>
                <x-typography variant="h4">Apply to the startup program</x-typography>
            </div>
            <div style="display:grid;grid-template-columns:160px 1fr;align-items:center;gap:32px">
                <x-typography variant="body-sm" color="muted">h5</x-typography>
                <x-typography variant="h5">Card titles</x-typography>
            </div>
            <div style="display:grid;grid-template-columns:160px 1fr;align-items:center;gap:32px">
                <x-typography variant="body-sm" color="muted">h6</x-typography>
                <x-typography variant="h6">Smaller feature headers</x-typography>
            </div>
            <div style="display:grid;grid-template-columns:160px 1fr;align-items:center;gap:32px">
                <x-typography variant="body-sm" color="muted">body</x-typography>
                <x-typography variant="body">Primary body text used across documentation, marketing copy, and descriptions.</x-typography>
            </div>
            <div style="display:grid;grid-template-columns:160px 1fr;align-items:center;gap:32px">
                <x-typography variant="body-sm" color="muted">body-sm</x-typography>
                <x-typography variant="body-sm">Secondary body, table cells, navigation, and sidebar items.</x-typography>
            </div>
            <div style="display:grid;grid-template-columns:160px 1fr;align-items:center;gap:32px">
                <x-typography variant="body-sm" color="muted">body-xs</x-typography>
                <x-typography variant="body-xs">Captions, badges, helper text, and fine print.</x-typography>
            </div>
            <div style="display:grid;grid-template-columns:160px 1fr;align-items:center;gap:32px">
                <x-typography variant="body-sm" color="muted">code</x-typography>
                <x-typography variant="code">composer require flute/ui</x-typography>
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-typography variant="h1"&gt;Build better interfaces&lt;/x-typography&gt;
&lt;x-typography variant="h2"&gt;Built for the intelligence age&lt;/x-typography&gt;
&lt;x-typography variant="h3"&gt;Pricing on your terms&lt;/x-typography&gt;
&lt;x-typography variant="body"&gt;Primary body text.&lt;/x-typography&gt;
&lt;x-typography variant="body-sm"&gt;Secondary body.&lt;/x-typography&gt;
&lt;x-typography variant="body-xs"&gt;Fine print.&lt;/x-typography&gt;
&lt;x-typography variant="code"&gt;composer require flute/ui&lt;/x-typography&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Primitives</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:36rem;display:flex;flex-direction:column;gap:16px">
            <x-typography variant="h1">Dashboard</x-typography>
            <x-typography variant="body">Pick the variant explicitly — each maps to a semantic element by default, so you never learn a second styling system.</x-typography>
            <x-typography variant="body-sm" color="muted">Body copy supports base, sm, and xs sizes.</x-typography>
            <x-typography variant="code">variant="code"</x-typography>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-typography variant="h1"&gt;Dashboard&lt;/x-typography&gt;
&lt;x-typography variant="body"&gt;Explicit composition.&lt;/x-typography&gt;
&lt;x-typography variant="body-sm" color="muted"&gt;Smaller body.&lt;/x-typography&gt;
&lt;x-typography variant="code"&gt;variant="code"&lt;/x-typography&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Prose</h2>
    <div class="cd-example__stage" style="display:block">
        <x-typography-prose style="max-width:36rem;display:flex;flex-direction:column;gap:12px">
            <h1>Prose title</h1>
            <p>Prose is for authored content where the markup is already semantic and the kit applies the default typography rhythm.</p>
            <h2>Section title</h2>
            <p>Inline code like <code>render</code> receives the same code treatment as the Typography primitive.</p>
        </x-typography-prose>
    </div>
<pre class="cd-code"><code>&lt;x-typography-prose&gt;
    &lt;h1&gt;Prose title&lt;/h1&gt;
    &lt;p&gt;Authored content with the default typography rhythm.&lt;/p&gt;
    &lt;h2&gt;Section title&lt;/h2&gt;
    &lt;p&gt;Inline &lt;code&gt;code&lt;/code&gt; gets the code treatment.&lt;/p&gt;
&lt;/x-typography-prose&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Custom Element (as)</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:36rem;display:flex;flex-direction:column;gap:16px">
            <x-typography variant="h1" as="h2">H1 visual style, h2 semantic element</x-typography>
            <x-typography as="span">The <code>as</code> prop swaps the underlying element while preserving the variant styles.</x-typography>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-typography variant="h1" as="h2"&gt;H1 style, h2 element&lt;/x-typography&gt;
&lt;x-typography as="span"&gt;Swap the underlying element.&lt;/x-typography&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Weight, Align &amp; Truncate</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:36rem;display:flex;flex-direction:column;gap:14px">
            <x-typography weight="bold">Bold body weight override</x-typography>
            <x-typography weight="medium">Medium body weight override</x-typography>
            <x-typography align="center">Centered body text</x-typography>
            <x-typography align="end">End-aligned body text</x-typography>
            <x-typography color="muted">Muted color body text</x-typography>
            <x-typography truncate>This very long line is truncated to a single line with an ellipsis when it overflows its container width.</x-typography>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-typography weight="bold"&gt;Bold weight&lt;/x-typography&gt;
&lt;x-typography align="center"&gt;Centered&lt;/x-typography&gt;
&lt;x-typography color="muted"&gt;Muted color&lt;/x-typography&gt;
&lt;x-typography truncate&gt;Truncated single line…&lt;/x-typography&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>variant</code></td><td><code>h1 | h2 | h3 | h4 | h5 | h6 | body | body-sm | body-xs | code</code></td><td><code>body</code></td><td>Semantic typography style</td></tr>
            <tr><td><code>as</code></td><td><code>string</code></td><td>—</td><td>Override the rendered tag (defaults from the variant)</td></tr>
            <tr><td><code>weight</code></td><td><code>normal | medium | semibold | bold</code></td><td>—</td><td>Font weight override</td></tr>
            <tr><td><code>align</code></td><td><code>start | center | end | justify</code></td><td>—</td><td>Text alignment</td></tr>
            <tr><td><code>color</code></td><td><code>default | muted</code></td><td>—</td><td>Text color</td></tr>
            <tr><td><code>truncate</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Truncate to one line with an ellipsis</td></tr>
        </tbody>
    </table>
</div>
