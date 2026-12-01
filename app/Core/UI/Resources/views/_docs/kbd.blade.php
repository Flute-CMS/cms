<p class="cd__lead">A keyboard key component for displaying shortcuts and key combinations.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Basic Usage</h2>
    <div class="cd-example__stage">
        <x-kbd>⌘K</x-kbd>
        <x-kbd>⇧P</x-kbd>
        <x-kbd>⌃C</x-kbd>
        <x-kbd>⌥D</x-kbd>
    </div>
<pre class="cd-code"><code>&lt;x-kbd&gt;⌘K&lt;/x-kbd&gt;
&lt;x-kbd&gt;⇧P&lt;/x-kbd&gt;
&lt;x-kbd&gt;⌃C&lt;/x-kbd&gt;
&lt;x-kbd&gt;⌥D&lt;/x-kbd&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Variants</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:12px">
            <div style="display:flex;align-items:center;gap:8px"><span>Copy:</span> <x-kbd>⌘C</x-kbd> <x-kbd variant="light">⌘C</x-kbd></div>
            <div style="display:flex;align-items:center;gap:8px"><span>Paste:</span> <x-kbd>⌘V</x-kbd> <x-kbd variant="light">⌘V</x-kbd></div>
            <div style="display:flex;align-items:center;gap:8px"><span>Cut:</span> <x-kbd>⌘X</x-kbd> <x-kbd variant="light">⌘X</x-kbd></div>
            <div style="display:flex;align-items:center;gap:8px"><span>Undo:</span> <x-kbd>⌘Z</x-kbd> <x-kbd variant="light">⌘Z</x-kbd></div>
            <div style="display:flex;align-items:center;gap:8px"><span>Redo:</span> <x-kbd>⌘⇧Z</x-kbd> <x-kbd variant="light">⌘⇧Z</x-kbd></div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-kbd&gt;⌘C&lt;/x-kbd&gt;
&lt;x-kbd variant="light"&gt;⌘C&lt;/x-kbd&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Inline Usage</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:16px">
            <p style="font-size:14px;margin:0">Press <x-kbd>Esc</x-kbd> to close the dialog.</p>
            <p style="font-size:14px;margin:0">Use <x-kbd>⌘K</x-kbd> to open the command palette.</p>
            <p style="font-size:14px;margin:0">Navigate with <x-kbd>↑</x-kbd> and <x-kbd>↓</x-kbd> arrow keys.</p>
            <p style="font-size:14px;margin:0">Save your work with <x-kbd>⌘S</x-kbd> regularly.</p>
        </div>
    </div>
<pre class="cd-code"><code>Press &lt;x-kbd&gt;Esc&lt;/x-kbd&gt; to close the dialog.
Use &lt;x-kbd&gt;⌘K&lt;/x-kbd&gt; to open the command palette.</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Navigation Keys</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:16px">
            <div style="display:flex;align-items:center;gap:8px">
                <span style="font-size:14px;color:var(--flute-muted, #888)">Arrow Keys:</span>
                <x-kbd>↑</x-kbd> <x-kbd>↓</x-kbd> <x-kbd>←</x-kbd> <x-kbd>→</x-kbd>
            </div>
            <div style="display:flex;align-items:center;gap:8px">
                <span style="font-size:14px;color:var(--flute-muted, #888)">Page Navigation:</span>
                <x-kbd>PgUp</x-kbd> <x-kbd>PgDn</x-kbd> <x-kbd>Home</x-kbd> <x-kbd>End</x-kbd>
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-kbd&gt;↑&lt;/x-kbd&gt; &lt;x-kbd&gt;↓&lt;/x-kbd&gt; &lt;x-kbd&gt;←&lt;/x-kbd&gt; &lt;x-kbd&gt;→&lt;/x-kbd&gt;
&lt;x-kbd&gt;PgUp&lt;/x-kbd&gt; &lt;x-kbd&gt;PgDn&lt;/x-kbd&gt; &lt;x-kbd&gt;Home&lt;/x-kbd&gt; &lt;x-kbd&gt;End&lt;/x-kbd&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Special Keys</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:12px">
            <p style="font-size:14px;margin:0">Press <x-kbd>⏎</x-kbd> to confirm or <x-kbd>⎋</x-kbd> to cancel.</p>
            <p style="font-size:14px;margin:0">Use <x-kbd>⇥</x-kbd> to navigate between form fields and <x-kbd>⇧⇥</x-kbd> to go back.</p>
            <p style="font-size:14px;margin:0">Hold <x-kbd>Space</x-kbd> to temporarily enable panning mode.</p>
        </div>
    </div>
<pre class="cd-code"><code>Press &lt;x-kbd&gt;⏎&lt;/x-kbd&gt; to confirm or &lt;x-kbd&gt;⎋&lt;/x-kbd&gt; to cancel.
Use &lt;x-kbd&gt;⇥&lt;/x-kbd&gt; to navigate and &lt;x-kbd&gt;⇧⇥&lt;/x-kbd&gt; to go back.</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Instructional Text</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="border-radius:10px;background:var(--flute-surface, rgba(255,255,255,.04));padding:16px;max-width:360px">
            <h4 style="margin:0 0 8px;font-size:14px;font-weight:600">Quick Actions</h4>
            <ul style="list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:8px;font-size:14px">
                <li>• Open search: <x-kbd>⌘K</x-kbd></li>
                <li>• Toggle sidebar: <x-kbd>⌘B</x-kbd></li>
                <li>• New file: <x-kbd>⌘N</x-kbd></li>
                <li>• Quick save: <x-kbd>⌘S</x-kbd></li>
            </ul>
        </div>
    </div>
<pre class="cd-code"><code>&lt;li&gt;• Open search: &lt;x-kbd&gt;⌘K&lt;/x-kbd&gt;&lt;/li&gt;
&lt;li&gt;• Toggle sidebar: &lt;x-kbd&gt;⌘B&lt;/x-kbd&gt;&lt;/li&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Tooltip</h2>
    <div class="cd-example__stage">
        <x-kbd abbr="Command">⌘</x-kbd>
        <x-kbd abbr="Shift">⇧</x-kbd>
        <x-kbd abbr="Escape">⎋</x-kbd>
    </div>
<pre class="cd-code"><code>&lt;x-kbd abbr="Command"&gt;⌘&lt;/x-kbd&gt;
&lt;x-kbd abbr="Shift"&gt;⇧&lt;/x-kbd&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>variant</code></td><td><code>default | light</code></td><td><code>default</code></td><td>Visual style of the key cap</td></tr>
            <tr><td><code>abbr</code></td><td><code>string</code></td><td>—</td><td>Wraps the content in an <code>&lt;abbr&gt;</code> with this tooltip title</td></tr>
            <tr><td><code>title</code></td><td><code>string</code></td><td>—</td><td>Alias for <code>abbr</code> (used when <code>abbr</code> is absent)</td></tr>
        </tbody>
    </table>
</div>
