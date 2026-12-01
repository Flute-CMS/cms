<p class="cd__lead">A floating panel anchored to a trigger button, used to show contextual content, actions, or rich cards on click.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage">
        <x-popover id="docs-popover-basic" trigger="Click me" heading="Popover Title">
            <p class="mt-2 text-sm text-muted">This is the popover content. You can put any content here.</p>
        </x-popover>
    </div>
<pre class="cd-code"><code>&lt;x-popover id="basic" trigger="Click me" heading="Popover Title"&gt;
    &lt;p class="mt-2 text-sm text-muted"&gt;This is the popover content.&lt;/p&gt;
&lt;/x-popover&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Arrow</h2>
    <div class="cd-example__stage">
        <x-popover id="docs-popover-arrow" trigger="With Arrow" heading="Popover with Arrow">
            <p class="mt-2 text-sm text-muted">The arrow shows which element triggered the popover.</p>
        </x-popover>
    </div>
<pre class="cd-code"><code>&lt;x-popover id="arrow" trigger="With Arrow" heading="Popover with Arrow"&gt;
    &lt;p class="mt-2 text-sm text-muted"&gt;The arrow shows which element triggered the popover.&lt;/p&gt;
&lt;/x-popover&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Placement</h2>
    <div class="cd-example__stage" style="gap:16px;flex-wrap:wrap">
        <x-popover id="docs-popover-top" trigger="Top" placement="top">
            <p class="text-sm">Top placement</p>
        </x-popover>
        <x-popover id="docs-popover-left" trigger="Left" placement="left">
            <p class="text-sm">Left placement</p>
        </x-popover>
        <x-popover id="docs-popover-right" trigger="Right" placement="right">
            <p class="text-sm">Right placement</p>
        </x-popover>
        <x-popover id="docs-popover-bottom" trigger="Bottom" placement="bottom">
            <p class="text-sm">Bottom placement</p>
        </x-popover>
    </div>
<pre class="cd-code"><code>&lt;x-popover id="top" trigger="Top" placement="top"&gt;
    &lt;p class="text-sm"&gt;Top placement&lt;/p&gt;
&lt;/x-popover&gt;
&lt;x-popover id="left" trigger="Left" placement="left"&gt;…&lt;/x-popover&gt;
&lt;x-popover id="right" trigger="Right" placement="right"&gt;…&lt;/x-popover&gt;
&lt;x-popover id="bottom" trigger="Bottom" placement="bottom"&gt;…&lt;/x-popover&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Interactive Content</h2>
    <div class="cd-example__stage">
        <x-popover id="docs-popover-profile" trigger="Sarah Johnson">
            <div style="width:280px">
                <div style="display:flex;align-items:center;justify-content:space-between;gap:12px">
                    <div style="display:flex;align-items:center;gap:12px">
                        <x-avatar size="md" fallback="SJ" variant="accent" soft />
                        <div>
                            <p style="font-weight:600">Sarah Johnson</p>
                            <p class="text-sm text-muted">@sarahj</p>
                        </div>
                    </div>
                    <x-button size="sm" type="secondary">Follow</x-button>
                </div>
                <p class="mt-3 text-sm text-muted" style="margin-top:12px">Product designer and creative director. Building beautiful experiences that matter.</p>
                <div style="display:flex;gap:16px;margin-top:12px">
                    <div><span style="font-weight:600">892</span> <span class="text-sm text-muted">Following</span></div>
                    <div><span style="font-weight:600">12.5K</span> <span class="text-sm text-muted">Followers</span></div>
                </div>
            </div>
        </x-popover>
    </div>
<pre class="cd-code"><code>&lt;x-popover id="profile" trigger="Sarah Johnson"&gt;
    &lt;div style="width:280px"&gt;
        &lt;x-avatar size="md" fallback="SJ" variant="accent" soft /&gt;
        &lt;x-button size="sm" type="secondary"&gt;Follow&lt;/x-button&gt;
    &lt;/div&gt;
&lt;/x-popover&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>id</code></td><td><code>string</code></td><td><code>popover</code></td><td>Unique id linking the trigger to its dialog</td></tr>
            <tr><td><code>trigger</code></td><td><code>string</code></td><td>—</td><td>Label of the trigger button (falls back to the id)</td></tr>
            <tr><td><code>heading</code></td><td><code>string</code></td><td>—</td><td>Optional dialog title, wired as the accessible label</td></tr>
            <tr><td><code>placement</code></td><td><code>top | bottom | left | right</code></td><td><code>bottom</code></td><td>Side the panel is anchored to relative to the trigger</td></tr>
            <tr><td><code>slot</code></td><td><code>content</code></td><td>—</td><td>Body content rendered inside the popover dialog</td></tr>
        </tbody>
    </table>
</div>
