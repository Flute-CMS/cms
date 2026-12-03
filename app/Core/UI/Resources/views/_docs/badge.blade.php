<p class="cd__lead">Displays a small indicator positioned relative to another element — notification counts, status dots, and labels. Wrap the subject and the badge together in <code>&lt;x-badge-anchor&gt;</code>.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage" style="gap:24px">
        <x-badge-anchor>
            <x-avatar variant="success" fallback="JD" />
            <x-badge type="danger" size="sm">5</x-badge>
        </x-badge-anchor>
        <x-badge-anchor>
            <x-avatar variant="warning" fallback="AB" />
            <x-badge type="accent" size="sm">New</x-badge>
        </x-badge-anchor>
        <x-badge-anchor>
            <x-avatar variant="accent" fallback="CD" />
            <x-badge type="success" placement="bottom-right" size="sm" />
        </x-badge-anchor>
    </div>
<pre class="cd-code"><code>&lt;x-badge-anchor&gt;
    &lt;x-avatar fallback="JD" /&gt;
    &lt;x-badge type="danger" size="sm"&gt;5&lt;/x-badge&gt;
&lt;/x-badge-anchor&gt;

&lt;x-badge-anchor&gt;
    &lt;x-avatar fallback="CD" /&gt;
    &lt;x-badge type="success" placement="bottom-right" size="sm" /&gt;
&lt;/x-badge-anchor&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Colors</h2>
    <div class="cd-example__stage" style="gap:24px">
        @foreach (['default', 'accent', 'success', 'warning', 'danger'] as $c)
            <x-badge-anchor>
                <x-avatar variant="success" fallback="JD" />
                <x-badge :type="$c" placement="bottom-right" size="sm" />
            </x-badge-anchor>
        @endforeach
    </div>
<pre class="cd-code"><code>&lt;x-badge type="default"  placement="bottom-right" size="sm" /&gt;
&lt;x-badge type="accent"   placement="bottom-right" size="sm" /&gt;
&lt;x-badge type="success"  placement="bottom-right" size="sm" /&gt;
&lt;x-badge type="warning"  placement="bottom-right" size="sm" /&gt;
&lt;x-badge type="danger"   placement="bottom-right" size="sm" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Sizes</h2>
    <div class="cd-example__stage" style="gap:24px">
        <x-badge-anchor>
            <x-avatar size="sm" variant="success" fallback="JD" />
            <x-badge type="danger" size="sm">5</x-badge>
        </x-badge-anchor>
        <x-badge-anchor>
            <x-avatar variant="success" fallback="JD" />
            <x-badge type="danger" size="md">5</x-badge>
        </x-badge-anchor>
        <x-badge-anchor>
            <x-avatar size="lg" variant="success" fallback="JD" />
            <x-badge type="danger" size="lg">5</x-badge>
        </x-badge-anchor>
    </div>
<pre class="cd-code"><code>&lt;x-badge type="danger" size="sm"&gt;5&lt;/x-badge&gt;
&lt;x-badge type="danger" size="md"&gt;5&lt;/x-badge&gt;
&lt;x-badge type="danger" size="lg"&gt;5&lt;/x-badge&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Variants</h2>
    <div class="cd-example__stage" style="flex-direction:column;align-items:stretch;gap:24px">
        @foreach (['primary', 'secondary', 'soft'] as $v)
            <div style="display:flex;flex-direction:column;gap:12px">
                <h3 style="margin:0;font-size:13px;font-weight:600;text-transform:capitalize;opacity:.6">{{ $v }}</h3>
                <div style="display:flex;align-items:center;gap:24px">
                    @foreach (['accent', 'default', 'success', 'warning', 'danger'] as $c)
                        <x-badge-anchor>
                            <x-avatar variant="success" fallback="JD" />
                            <x-badge :type="$c" :variant="$v" size="sm">5</x-badge>
                        </x-badge-anchor>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
<pre class="cd-code"><code>&lt;x-badge type="accent"  variant="primary"   size="sm"&gt;5&lt;/x-badge&gt;
&lt;x-badge type="success" variant="secondary" size="sm"&gt;5&lt;/x-badge&gt;
&lt;x-badge type="danger"  variant="soft"      size="sm"&gt;5&lt;/x-badge&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Placements</h2>
    <div class="cd-example__stage" style="gap:32px">
        @foreach (['top-right', 'top-left', 'bottom-right', 'bottom-left'] as $p)
            <div style="display:flex;flex-direction:column;align-items:center;gap:8px">
                <x-badge-anchor>
                    <x-avatar variant="success" fallback="JD" />
                    <x-badge type="accent" :placement="$p" size="sm" />
                </x-badge-anchor>
                <span style="font-size:12px;opacity:.6">{{ $p }}</span>
            </div>
        @endforeach
    </div>
<pre class="cd-code"><code>&lt;x-badge type="accent" placement="top-right"    size="sm" /&gt;
&lt;x-badge type="accent" placement="top-left"     size="sm" /&gt;
&lt;x-badge type="accent" placement="bottom-right" size="sm" /&gt;
&lt;x-badge type="accent" placement="bottom-left"  size="sm" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Content</h2>
    <div class="cd-example__stage" style="gap:24px">
        <x-badge-anchor>
            <x-avatar variant="success" fallback="JD" />
            <x-badge type="danger" size="sm">5</x-badge>
        </x-badge-anchor>
        <x-badge-anchor>
            <x-avatar variant="success" fallback="JD" />
            <x-badge type="danger" size="sm">New</x-badge>
        </x-badge-anchor>
        <x-badge-anchor>
            <x-avatar variant="success" fallback="JD" />
            <x-badge type="danger" size="sm" max="99">120</x-badge>
        </x-badge-anchor>
        <x-badge-anchor>
            <x-avatar variant="success" fallback="JD" />
            <x-badge type="accent" size="sm" icon="sl.linear.bell" />
        </x-badge-anchor>
    </div>
<pre class="cd-code"><code>&lt;x-badge type="danger" size="sm"&gt;5&lt;/x-badge&gt;
&lt;x-badge type="danger" size="sm"&gt;New&lt;/x-badge&gt;
&lt;x-badge type="danger" size="sm" max="99"&gt;120&lt;/x-badge&gt;
&lt;x-badge type="accent" size="sm" icon="sl.linear.bell" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Dot Badge</h2>
    <div class="cd-example__stage" style="gap:24px">
        @foreach (['accent', 'success', 'warning', 'danger'] as $c)
            <x-badge-anchor>
                <x-avatar variant="success" fallback="JD" />
                <x-badge :type="$c" placement="bottom-right" size="sm" />
            </x-badge-anchor>
        @endforeach
    </div>
<pre class="cd-code"><code>&lt;x-badge type="success" placement="bottom-right" size="sm" /&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>type</code></td><td><code>default | accent | info | success | warning | error | danger</code></td><td><code>default</code></td><td>Color of the badge</td></tr>
            <tr><td><code>variant</code></td><td><code>primary | secondary | soft</code></td><td><code>secondary</code></td><td>Visual style (fill vs soft)</td></tr>
            <tr><td><code>size</code></td><td><code>sm | md | lg</code></td><td><code>md</code></td><td>Size of the badge</td></tr>
            <tr><td><code>placement</code></td><td><code>top-right | top-left | bottom-right | bottom-left</code></td><td>—</td><td>Anchored position (requires <code>&lt;x-badge-anchor&gt;</code> parent)</td></tr>
            <tr><td><code>icon</code></td><td><code>string</code></td><td>—</td><td>Icon path rendered inside the badge</td></tr>
            <tr><td><code>max</code></td><td><code>number</code></td><td>—</td><td>Collapse a numeric count over this value to "{max}+"</td></tr>
            <tr><td><code>soft</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Shorthand for the soft variant</td></tr>
        </tbody>
    </table>
</div>
