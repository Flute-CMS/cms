<p class="cd__lead">A styled anchor component for navigation with a built-in external-link icon revealed on hover.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage"><x-link href="#" external>Call to action</x-link></div>
<pre class="cd-code"><code>&lt;x-link href="#" external&gt;Call to action&lt;/x-link&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Basic Link</h2>
    <div class="cd-example__stage"><x-link href="#">Plain navigation link</x-link></div>
<pre class="cd-code"><code>&lt;x-link href="#"&gt;Plain navigation link&lt;/x-link&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Custom Icon</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:12px;align-items:flex-start">
            <x-link href="#">External link <x-icon path="sl.linear.square-arrow-right-up" /></x-link>
            <x-link href="#">Go to page <x-icon path="sl.linear.link" /></x-link>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-link href="#"&gt;External link &lt;x-icon path="sl.linear.square-arrow-right-up" /&gt;&lt;/x-link&gt;
&lt;x-link href="#"&gt;Go to page &lt;x-icon path="sl.linear.link" /&gt;&lt;/x-link&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Icon Placement</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:12px;align-items:flex-start">
            <x-link href="#">Icon at end (default) <x-icon path="sl.linear.arrow-right-up" /></x-link>
            <x-link href="#"><x-icon path="sl.linear.arrow-right" /> Icon at start</x-link>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-link href="#"&gt;Icon at end (default) &lt;x-icon path="sl.linear.arrow-right-up" /&gt;&lt;/x-link&gt;
&lt;x-link href="#"&gt;&lt;x-icon path="sl.linear.arrow-right" /&gt; Icon at start&lt;/x-link&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">External</h2>
    <div class="cd-example__stage">
        <x-link href="https://example.com" external>Open in a new tab</x-link>
    </div>
<pre class="cd-code"><code>&lt;x-link href="https://example.com" external&gt;Open in a new tab&lt;/x-link&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Text Decoration</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:16px;align-items:flex-start">
            <x-link href="#" external>Hover to see the underline</x-link>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-link href="#" external&gt;Hover to see the underline&lt;/x-link&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>href</code></td><td><code>string</code></td><td>—</td><td>Destination URL for the anchor</td></tr>
            <tr><td><code>external</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Open in a new tab (<code>target="_blank" rel="noopener"</code>) and reveal the built-in external-link glyph on hover/focus</td></tr>
            <tr><td><code>type</code></td><td><code>string</code></td><td><code>primary</code></td><td>Accepted for source-compat with the legacy theme link; the kit ships a single link style so it has no visual effect</td></tr>
        </tbody>
    </table>
</div>
