<p class="cd__lead">A thin rule that visually or semantically separates content, horizontally or vertically.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:28rem">
            <div style="display:flex;flex-direction:column;gap:4px">
                <h4 style="font-weight:500">Flute UI Kit</h4>
                <p style="font-size:.875rem;color:var(--text-muted,#8b8b8b)">Beautiful, fast and modern components.</p>
            </div>
            <x-separator style="margin:1rem 0" />
            <div style="display:flex;align-items:center;gap:1rem;font-size:.875rem;height:1.25rem">
                <div>Blog</div>
                <x-separator orientation="vertical" />
                <div>Docs</div>
                <x-separator orientation="vertical" />
                <div>Source</div>
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-separator /&gt;

&lt;div style="display:flex;align-items:center;gap:1rem;height:1.25rem"&gt;
    &lt;div&gt;Blog&lt;/div&gt;
    &lt;x-separator orientation="vertical" /&gt;
    &lt;div&gt;Docs&lt;/div&gt;
    &lt;x-separator orientation="vertical" /&gt;
    &lt;div&gt;Source&lt;/div&gt;
&lt;/div&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Variants</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;align-items:center;gap:12px;max-width:28rem;margin:0 auto">
            <div>Default Variant</div>
            <x-separator variant="default" />
            <div>Secondary Variant</div>
            <x-separator variant="secondary" />
            <div>Tertiary Variant</div>
            <x-separator variant="tertiary" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-separator variant="default" /&gt;
&lt;x-separator variant="secondary" /&gt;
&lt;x-separator variant="tertiary" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Vertical</h2>
    <div class="cd-example__stage">
        <div style="display:flex;align-items:center;gap:1rem;font-size:.875rem;height:1.25rem">
            <div>Blog</div>
            <x-separator orientation="vertical" />
            <div>Docs</div>
            <x-separator orientation="vertical" />
            <div>Source</div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;div style="display:flex;align-items:center;gap:1rem;height:1.25rem"&gt;
    &lt;div&gt;Blog&lt;/div&gt;
    &lt;x-separator orientation="vertical" /&gt;
    &lt;div&gt;Docs&lt;/div&gt;
    &lt;x-separator orientation="vertical" /&gt;
    &lt;div&gt;Source&lt;/div&gt;
&lt;/div&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Label</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:28rem;margin:0 auto;display:flex;flex-direction:column;gap:1rem">
            <x-separator>OR</x-separator>
            <x-separator>Continue with</x-separator>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-separator&gt;OR&lt;/x-separator&gt;
&lt;x-separator&gt;Continue with&lt;/x-separator&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Content</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:28rem;display:flex;flex-direction:column;gap:1rem">
            @php($rows = [
                ['icon' => 'sl.linear.bell', 'title' => 'Set Up Notifications', 'sub' => 'Receive account activity updates'],
                ['icon' => 'sl.linear.compass', 'title' => 'Set up Browser Extension', 'sub' => 'Connect your browser to your account'],
                ['icon' => 'tb.outline.coins', 'title' => 'Mint Collectible', 'sub' => 'Create your first collectible'],
            ])
            @foreach ($rows as $i => $row)
                <div>
                    <div style="display:flex;align-items:center;gap:.75rem">
                        <span style="display:inline-flex;align-items:center;justify-content:center;width:3rem;height:3rem;border-radius:.75rem;background:var(--surface-secondary,#2a2a2a);font-size:1.5rem">
                            <x-icon path="{{ $row['icon'] }}" />
                        </span>
                        <div style="flex:1">
                            <h4 style="font-size:.875rem;font-weight:500">{{ $row['title'] }}</h4>
                            <p style="font-size:.875rem;color:var(--text-muted,#8b8b8b)">{{ $row['sub'] }}</p>
                        </div>
                    </div>
                    @if ($i < count($rows) - 1)
                        <x-separator style="margin:1rem 0" />
                    @endif
                </div>
            @endforeach
        </div>
    </div>
<pre class="cd-code"><code>&lt;div style="display:flex;align-items:center;gap:.75rem"&gt;
    &lt;span class="icon-badge"&gt;&lt;x-icon path="sl.linear.bell" /&gt;&lt;/span&gt;
    &lt;div&gt;
        &lt;h4&gt;Set Up Notifications&lt;/h4&gt;
        &lt;p&gt;Receive account activity updates&lt;/p&gt;
    &lt;/div&gt;
&lt;/div&gt;
&lt;x-separator style="margin:1rem 0" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Surface</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:2rem">
            @foreach (['default', 'secondary', 'tertiary', 'transparent'] as $sv)
                <x-surface variant="{{ $sv }}" style="display:flex;flex-direction:column;gap:.75rem;min-width:320px;max-width:28rem;border-radius:1.5rem;padding:1.5rem">
                    <h3 style="font-size:1rem;font-weight:600">{{ ucfirst($sv) }} Surface</h3>
                    <x-separator variant="{{ $sv === 'transparent' ? 'default' : $sv }}" />
                    <p style="font-size:.875rem;color:var(--text-muted,#8b8b8b)">Surface Content</p>
                </x-surface>
            @endforeach
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-surface variant="secondary"&gt;
    &lt;h3&gt;Secondary Surface&lt;/h3&gt;
    &lt;x-separator variant="secondary" /&gt;
    &lt;p&gt;Surface Content&lt;/p&gt;
&lt;/x-surface&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>orientation</code></td><td><code>horizontal | vertical</code></td><td><code>horizontal</code></td><td>Direction the rule runs in</td></tr>
            <tr><td><code>variant</code></td><td><code>default | secondary | tertiary</code></td><td><code>default</code></td><td>Contrast of the rule; pick the one matching the surface it sits on</td></tr>
            <tr><td><code>slot</code></td><td><code>content</code></td><td>—</td><td>Optional label rendered centered, splitting the rule in two</td></tr>
        </tbody>
    </table>
</div>
