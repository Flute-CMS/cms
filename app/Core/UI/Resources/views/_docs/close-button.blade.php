<p class="cd__lead">A compact icon button for dismissing overlays, alerts, drawers and dialogs.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage"><x-close-button><x-icon path="tb.outline.x" /></x-close-button></div>
<pre class="cd-code"><code>&lt;x-close-button&gt;&lt;x-icon path="tb.outline.x" /&gt;&lt;/x-close-button&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Variants</h2>
    <div class="cd-example__stage">
        <div style="display:flex;flex-direction:column;align-items:center;gap:8px">
            <x-close-button><x-icon path="tb.outline.x" /></x-close-button>
            <span style="font-size:12px;opacity:.6">Default</span>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-close-button&gt;&lt;x-icon path="tb.outline.x" /&gt;&lt;/x-close-button&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Custom Icon</h2>
    <div class="cd-example__stage">
        <div style="display:flex;align-items:center;gap:16px">
            <div style="display:flex;flex-direction:column;align-items:center;gap:8px">
                <x-close-button><x-icon path="sl.linear.close-circle" /></x-close-button>
                <span style="font-size:12px;opacity:.6">Circle Xmark</span>
            </div>
            <div style="display:flex;flex-direction:column;align-items:center;gap:8px">
                <x-close-button><x-icon path="sl.linear.close-square" /></x-close-button>
                <span style="font-size:12px;opacity:.6">Square Xmark</span>
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-close-button&gt;&lt;x-icon path="sl.linear.close-circle" /&gt;&lt;/x-close-button&gt;
&lt;x-close-button&gt;&lt;x-icon path="sl.linear.close-square" /&gt;&lt;/x-close-button&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Accessible Label</h2>
    <div class="cd-example__stage">
        <x-close-button ariaLabel="Dismiss notification"><x-icon path="tb.outline.x" /></x-close-button>
    </div>
<pre class="cd-code"><code>&lt;x-close-button ariaLabel="Dismiss notification"&gt;
    &lt;x-icon path="tb.outline.x" /&gt;
&lt;/x-close-button&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">In Context</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;width:340px;max-width:100%;padding:12px 16px;border:1px solid var(--border, rgba(128,128,128,.25));border-radius:12px">
            <span style="font-size:14px">Your changes have been saved.</span>
            <x-close-button ariaLabel="Dismiss"><x-icon path="tb.outline.x" /></x-close-button>
        </div>
    </div>
<pre class="cd-code"><code>&lt;div class="alert"&gt;
    &lt;span&gt;Your changes have been saved.&lt;/span&gt;
    &lt;x-close-button ariaLabel="Dismiss"&gt;&lt;x-icon path="tb.outline.x" /&gt;&lt;/x-close-button&gt;
&lt;/div&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>ariaLabel</code></td><td><code>string</code></td><td><code>Close</code></td><td>Accessible label announced to screen readers</td></tr>
            <tr><td><code>class</code></td><td><code>string</code></td><td>—</td><td>Extra CSS classes appended to the button</td></tr>
            <tr><td><code>slot</code></td><td><code>content</code></td><td>—</td><td>The icon rendered inside the button</td></tr>
        </tbody>
    </table>
</div>
