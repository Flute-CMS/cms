<p class="cd__lead">A placeholder to show a loading state while content is being fetched.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Basic</h2>
    <div class="cd-example__stage">
        <div style="width:250px;display:flex;flex-direction:column;gap:20px;padding:16px;border-radius:8px;background:var(--flute-surface-2,rgba(120,120,120,.06))">
            <x-skeleton height="128px" radius="8px" />
            <div style="display:flex;flex-direction:column;gap:12px">
                <x-skeleton height="12px" width="60%" radius="8px" />
                <x-skeleton height="12px" width="80%" radius="8px" />
                <x-skeleton height="12px" width="40%" radius="8px" />
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-skeleton height="128px" radius="8px" /&gt;
&lt;x-skeleton height="12px" width="60%" radius="8px" /&gt;
&lt;x-skeleton height="12px" width="80%" radius="8px" /&gt;
&lt;x-skeleton height="12px" width="40%" radius="8px" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Text Content</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:100%;max-width:448px;display:flex;flex-direction:column;gap:12px">
            <x-skeleton height="16px" width="100%" radius="4px" />
            <x-skeleton height="16px" width="83%" radius="4px" />
            <x-skeleton height="16px" width="66%" radius="4px" />
            <x-skeleton height="16px" width="100%" radius="4px" />
            <x-skeleton height="16px" width="50%" radius="4px" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-skeleton height="16px" width="100%" radius="4px" /&gt;
&lt;x-skeleton height="16px" width="83%" radius="4px" /&gt;
&lt;x-skeleton height="16px" width="66%" radius="4px" /&gt;
&lt;x-skeleton height="16px" width="100%" radius="4px" /&gt;
&lt;x-skeleton height="16px" width="50%" radius="4px" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">User Profile</h2>
    <div class="cd-example__stage">
        <div style="display:flex;align-items:center;gap:12px">
            <x-skeleton height="40px" width="40px" radius="9999px" style="flex-shrink:0" />
            <div style="flex:1;display:flex;flex-direction:column;gap:8px">
                <x-skeleton height="12px" width="144px" radius="8px" />
                <x-skeleton height="12px" width="96px" radius="8px" />
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-skeleton height="40px" width="40px" radius="9999px" /&gt;
&lt;x-skeleton height="12px" width="144px" radius="8px" /&gt;
&lt;x-skeleton height="12px" width="96px" radius="8px" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">List</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:100%;max-width:384px;display:flex;flex-direction:column;gap:16px">
            @foreach (range(1, 3) as $row)
                <div style="display:flex;align-items:center;gap:12px">
                    <x-skeleton height="40px" width="40px" radius="8px" style="flex-shrink:0" />
                    <div style="flex:1;display:flex;flex-direction:column;gap:8px">
                        <x-skeleton height="12px" width="100%" radius="4px" />
                        <x-skeleton height="12px" width="80%" radius="4px" />
                    </div>
                </div>
            @endforeach
        </div>
    </div>
<pre class="cd-code"><code>@foreach (range(1, 3) as $row)
    &lt;div style="display:flex;align-items:center;gap:12px"&gt;
        &lt;x-skeleton height="40px" width="40px" radius="8px" /&gt;
        &lt;div style="flex:1;display:flex;flex-direction:column;gap:8px"&gt;
            &lt;x-skeleton height="12px" width="100%" radius="4px" /&gt;
            &lt;x-skeleton height="12px" width="80%" radius="4px" /&gt;
        &lt;/div&gt;
    &lt;/div&gt;
@endforeach</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Card</h2>
    <div class="cd-example__stage">
        <div style="width:250px;display:flex;flex-direction:column;gap:20px;padding:16px;border-radius:8px;background:var(--flute-surface-1,rgba(120,120,120,.1))">
            <x-skeleton height="128px" radius="8px" />
            <div style="display:flex;flex-direction:column;gap:12px">
                <x-skeleton height="12px" width="60%" radius="8px" />
                <x-skeleton height="12px" width="80%" radius="8px" />
                <x-skeleton height="12px" width="40%" radius="8px" />
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;div class="card"&gt;
    &lt;x-skeleton height="128px" radius="8px" /&gt;
    &lt;x-skeleton height="12px" width="60%" radius="8px" /&gt;
    &lt;x-skeleton height="12px" width="80%" radius="8px" /&gt;
    &lt;x-skeleton height="12px" width="40%" radius="8px" /&gt;
&lt;/div&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Grid</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:100%;max-width:576px;display:grid;grid-template-columns:repeat(3,1fr);gap:16px">
            <x-skeleton height="96px" radius="12px" />
            <x-skeleton height="96px" radius="12px" />
            <x-skeleton height="96px" radius="12px" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;div style="display:grid;grid-template-columns:repeat(3,1fr);gap:16px"&gt;
    &lt;x-skeleton height="96px" radius="12px" /&gt;
    &lt;x-skeleton height="96px" radius="12px" /&gt;
    &lt;x-skeleton height="96px" radius="12px" /&gt;
&lt;/div&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Animation Types</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:24px;width:100%;max-width:576px">
            @foreach (['shimmer' => 'Shimmer', 'pulse' => 'Pulse', 'none' => 'None'] as $anim => $label)
                <div style="display:flex;flex-direction:column;gap:8px">
                    <p style="font-size:12px;opacity:.6;margin:0">{{ $label }}</p>
                    <div style="display:flex;flex-direction:column;gap:12px;padding:16px;border-radius:8px;background:var(--flute-surface-2,rgba(120,120,120,.06))">
                        <x-skeleton animation="{{ $anim }}" height="80px" radius="8px" />
                        <x-skeleton animation="{{ $anim }}" height="12px" width="60%" radius="8px" />
                        <x-skeleton animation="{{ $anim }}" height="12px" width="80%" radius="8px" />
                    </div>
                </div>
            @endforeach
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-skeleton animation="shimmer" height="80px" radius="8px" /&gt;
&lt;x-skeleton animation="pulse" height="80px" radius="8px" /&gt;
&lt;x-skeleton animation="none" height="80px" radius="8px" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Single Shimmer</h2>
    <div class="cd-example__stage" style="display:block">
        <div class="skeleton--shimmer" style="position:relative;display:grid;grid-template-columns:repeat(3,1fr);gap:16px;width:100%;max-width:576px;overflow:hidden;border-radius:12px">
            <x-skeleton animation="none" height="96px" radius="12px" />
            <x-skeleton animation="none" height="96px" radius="12px" />
            <x-skeleton animation="none" height="96px" radius="12px" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;div class="skeleton--shimmer" style="position:relative;overflow:hidden"&gt;
    &lt;x-skeleton animation="none" height="96px" radius="12px" /&gt;
    &lt;x-skeleton animation="none" height="96px" radius="12px" /&gt;
    &lt;x-skeleton animation="none" height="96px" radius="12px" /&gt;
&lt;/div&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>animation</code></td><td><code>pulse | shimmer | none</code></td><td><code>pulse</code></td><td>Loading animation style</td></tr>
            <tr><td><code>width</code></td><td><code>string</code></td><td>—</td><td>CSS width (e.g. <code>80%</code>, <code>40px</code>)</td></tr>
            <tr><td><code>height</code></td><td><code>string</code></td><td>—</td><td>CSS height (e.g. <code>12px</code>)</td></tr>
            <tr><td><code>radius</code></td><td><code>string</code></td><td>—</td><td>CSS border-radius (e.g. <code>8px</code>, <code>9999px</code>)</td></tr>
        </tbody>
    </table>
</div>
