<p class="cd__lead">A small floating label that appears on hover or focus to describe an element. Wrap any trigger and pass its text through the <code>content</code> prop.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage">
        <x-tooltip content="This is a tooltip"><x-button type="secondary">Hover me</x-button></x-tooltip>
        <x-tooltip content="More information"><x-button icon-only type="tertiary"><x-icon path="sl.linear.info-circle" /></x-button></x-tooltip>
    </div>
<pre class="cd-code"><code>&lt;x-tooltip content="This is a tooltip"&gt;
    &lt;x-button type="secondary"&gt;Hover me&lt;/x-button&gt;
&lt;/x-tooltip&gt;

&lt;x-tooltip content="More information"&gt;
    &lt;x-button icon-only type="tertiary"&gt;&lt;x-icon path="sl.linear.info-circle" /&gt;&lt;/x-button&gt;
&lt;/x-tooltip&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Placement</h2>
    <div class="cd-example__stage">
        <x-tooltip content="Top placement" placement="top"><x-button type="tertiary">Top</x-button></x-tooltip>
        <x-tooltip content="Left placement" placement="left"><x-button type="tertiary">Left</x-button></x-tooltip>
        <x-tooltip content="Right placement" placement="right"><x-button type="tertiary">Right</x-button></x-tooltip>
        <x-tooltip content="Bottom placement" placement="bottom"><x-button type="tertiary">Bottom</x-button></x-tooltip>
    </div>
<pre class="cd-code"><code>&lt;x-tooltip content="Top placement" placement="top"&gt;
    &lt;x-button type="tertiary"&gt;Top&lt;/x-button&gt;
&lt;/x-tooltip&gt;
&lt;x-tooltip content="Bottom placement" placement="bottom"&gt;
    &lt;x-button type="tertiary"&gt;Bottom&lt;/x-button&gt;
&lt;/x-tooltip&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Custom Trigger</h2>
    <div class="cd-example__stage">
        <x-tooltip content="Jane Doe — jane@example.com">
            <x-avatar size="sm" fallback="JD" alt="Jane Doe" />
        </x-tooltip>
        <x-tooltip content="Jane is currently online">
            <x-chip type="success" variant="soft"><x-icon path="sl.linear.check-circle" /> Active</x-chip>
        </x-tooltip>
        <x-tooltip content="This is a helpful tooltip with more detailed information about this feature.">
            <x-button icon-only type="tertiary"><x-icon path="sl.linear.question-circle" /></x-button>
        </x-tooltip>
    </div>
<pre class="cd-code"><code>&lt;x-tooltip content="Jane Doe — jane@example.com"&gt;
    &lt;x-avatar size="sm" fallback="JD" src="..." alt="Jane Doe" /&gt;
&lt;/x-tooltip&gt;

&lt;x-tooltip content="Jane is currently online"&gt;
    &lt;x-chip type="success" variant="soft"&gt;&lt;x-icon path="sl.linear.check-circle" /&gt; Active&lt;/x-chip&gt;
&lt;/x-tooltip&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Rich content</h2>
    <p class="cd__lead" style="margin-bottom:12px">Pass markup through the <code>content</code> slot instead of the prop and the tooltip renders a card: headings, lists, images, links and buttons all work. The runtime keeps such a tooltip open while the pointer is inside it, so its links stay clickable. Raw markup works the same way — point <code>data-tooltip</code> at a selector (<code>#id</code>, <code>.class</code> or <code>[attr]</code>) and the kit clones that element's children into the tooltip.</p>
    <div class="cd-example__stage">
        <x-tooltip placement="bottom">
            <x-slot:content>
                <strong>Rich tooltip</strong>
                <p style="margin:4px 0 8px">Any markup you like, including a <a href="#">link</a>.</p>
                <x-chip type="success" variant="soft">Interactive</x-chip>
            </x-slot:content>
            <x-button type="secondary">Hover for a card</x-button>
        </x-tooltip>
    </div>
<pre class="cd-code"><code>&lt;x-tooltip placement="bottom"&gt;
    &lt;x-slot:content&gt;
        &lt;strong&gt;Rich tooltip&lt;/strong&gt;
        &lt;p&gt;Any markup you like, including a &lt;a href="#"&gt;link&lt;/a&gt;.&lt;/p&gt;
    &lt;/x-slot:content&gt;
    &lt;x-button type="secondary"&gt;Hover for a card&lt;/x-button&gt;
&lt;/x-tooltip&gt;

&lt;span data-tooltip="#monitoring-pill-tooltip" data-tooltip-rich data-tooltip-placement="bottom"&gt;…&lt;/span&gt;
&lt;template id="monitoring-pill-tooltip"&gt;…any markup…&lt;/template&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>content</code></td><td><code>string</code></td><td>—</td><td>Text shown inside the floating tooltip. A selector (<code>#id</code>) clones that element's children instead.</td></tr>
            <tr><td><code>content</code> <em>(slot)</em></td><td><code>slot</code></td><td>—</td><td>Markup for the tooltip; rendered into a hidden <code>&lt;template&gt;</code> and cloned on open.</td></tr>
            <tr><td><code>data-tooltip-class</code> <em>(attr)</em></td><td><code>string</code></td><td>—</td><td>Extra class on the floating card, for module-specific skinning.</td></tr>
            <tr><td><code>placement</code></td><td><code>top | bottom | left | right</code></td><td><code>top</code></td><td>Preferred side of the trigger the tooltip appears on</td></tr>
        </tbody>
    </table>
</div>
