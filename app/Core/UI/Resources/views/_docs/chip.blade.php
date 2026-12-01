<p class="cd__lead">A compact element for tags, statuses and labels with colour and variant axes.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Basic</h2>
    <div class="cd-example__stage">
        <x-chip>Default</x-chip>
        <x-chip type="accent">Accent</x-chip>
        <x-chip type="success">Success</x-chip>
        <x-chip type="warning">Warning</x-chip>
        <x-chip type="danger">Danger</x-chip>
    </div>
<pre class="cd-code"><code>&lt;x-chip&gt;Default&lt;/x-chip&gt;
&lt;x-chip type="accent"&gt;Accent&lt;/x-chip&gt;
&lt;x-chip type="success"&gt;Success&lt;/x-chip&gt;
&lt;x-chip type="warning"&gt;Warning&lt;/x-chip&gt;
&lt;x-chip type="danger"&gt;Danger&lt;/x-chip&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Icon</h2>
    <div class="cd-example__stage">
        <x-chip icon="tb.outline.circle">Information</x-chip>
        <x-chip type="success" icon="sl.linear.check-circle">Completed</x-chip>
        <x-chip type="warning" icon="sl.linear.clock-circle">Pending</x-chip>
        <x-chip type="danger" icon="tb.outline.x">Failed</x-chip>
        <x-chip type="accent">Label <x-icon path="sl.linear.alt-arrow-down" /></x-chip>
    </div>
<pre class="cd-code"><code>&lt;x-chip icon="tb.outline.circle"&gt;Information&lt;/x-chip&gt;
&lt;x-chip type="success" icon="sl.linear.check-circle"&gt;Completed&lt;/x-chip&gt;
&lt;x-chip type="warning" icon="sl.linear.clock-circle"&gt;Pending&lt;/x-chip&gt;
&lt;x-chip type="danger" icon="tb.outline.x"&gt;Failed&lt;/x-chip&gt;
&lt;x-chip type="accent"&gt;Label &lt;x-icon path="sl.linear.alt-arrow-down" /&gt;&lt;/x-chip&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Statuses</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-wrap:wrap;gap:12px;margin-bottom:16px">
            <x-chip variant="primary" icon="tb.outline.circle">Default</x-chip>
            <x-chip type="success" variant="primary" icon="tb.outline.circle">Active</x-chip>
            <x-chip type="warning" variant="primary" icon="tb.outline.circle">Pending</x-chip>
            <x-chip type="danger" variant="primary" icon="tb.outline.circle">Inactive</x-chip>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:12px">
            <x-chip icon="sl.linear.info-circle">New Feature</x-chip>
            <x-chip type="success" icon="sl.linear.unread">Available</x-chip>
            <x-chip type="warning" icon="sl.linear.danger-triangle">Beta</x-chip>
            <x-chip type="danger" icon="sl.linear.forbidden-circle">Deprecated</x-chip>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-chip type="success" variant="primary" icon="tb.outline.circle"&gt;Active&lt;/x-chip&gt;
&lt;x-chip type="warning" icon="sl.linear.danger-triangle"&gt;Beta&lt;/x-chip&gt;
&lt;x-chip type="danger" icon="sl.linear.forbidden-circle"&gt;Deprecated&lt;/x-chip&gt;</code></pre>
</section>

@php
    $variants = ['primary', 'secondary', 'tertiary', 'soft'];
    $colors = ['accent', 'default', 'success', 'warning', 'danger'];
@endphp

<section class="cd-example">
    <h2 class="cd-example__title">Variants &amp; Sizes</h2>
    <div class="cd-example__stage" style="display:block;overflow-x:auto">
        @foreach (['lg', 'md', 'sm'] as $size)
            <h3 style="font-size:13px;font-weight:600;opacity:.7;text-transform:capitalize;margin:8px 0">{{ $size }}</h3>
            @foreach ($variants as $variant)
                <div style="display:flex;align-items:center;gap:12px;margin-bottom:10px">
                    <div style="width:80px;flex:0 0 auto;font-size:13px;opacity:.6;text-transform:capitalize">{{ $variant }}</div>
                    @foreach ($colors as $color)
                        <div style="width:120px;flex:0 0 auto;display:flex;justify-content:center">
                            <x-chip :type="$color" :variant="$variant" :size="$size" icon="tb.outline.circle-dashed">Label</x-chip>
                        </div>
                    @endforeach
                </div>
            @endforeach
        @endforeach
    </div>
<pre class="cd-code"><code>@@foreach (['lg', 'md', 'sm'] as $size)
  @@foreach (['primary', 'secondary', 'tertiary', 'soft'] as $variant)
    @@foreach (['accent', 'default', 'success', 'warning', 'danger'] as $color)
      &lt;x-chip :type="$color" :variant="$variant" :size="$size"&gt;Label&lt;/x-chip&gt;
    @@endforeach
  @@endforeach
@@endforeach</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Palette Matrix</h2>
    <div class="cd-example__stage" style="display:block;overflow-x:auto">
        @foreach ($variants as $variant)
            <div style="display:flex;align-items:center;gap:12px;margin-bottom:10px">
                <div style="width:80px;flex:0 0 auto;font-size:13px;opacity:.6;text-transform:capitalize">{{ $variant }}</div>
                @foreach ($colors as $color)
                    <div style="width:120px;flex:0 0 auto;display:flex;justify-content:center">
                        <x-chip :type="$color" :variant="$variant" style="text-transform:capitalize">{{ $color }}</x-chip>
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>
<pre class="cd-code"><code>&lt;x-chip type="success" variant="soft"&gt;Success&lt;/x-chip&gt;
&lt;x-chip type="danger" variant="primary"&gt;Danger&lt;/x-chip&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>type</code></td><td><code>default | accent | info | success | warning | danger | error</code></td><td><code>default</code></td><td>Colour axis of the chip</td></tr>
            <tr><td><code>variant</code></td><td><code>primary | secondary | tertiary | soft</code></td><td><code>secondary</code></td><td>Fill style of the chip</td></tr>
            <tr><td><code>size</code></td><td><code>sm | md | lg</code></td><td>—</td><td>Size of the chip</td></tr>
            <tr><td><code>soft</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Shortcut for the soft variant</td></tr>
            <tr><td><code>icon</code></td><td><code>string</code></td><td>—</td><td>Leading icon path (e.g. <code>tb.outline.circle</code>)</td></tr>
        </tbody>
    </table>
</div>
