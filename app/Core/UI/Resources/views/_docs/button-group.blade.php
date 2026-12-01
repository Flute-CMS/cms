<p class="cd__lead">A container that visually joins related buttons into a single segmented control. Layout only — put a separator span inside each button after the first.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage">
        <x-button-group>
            <x-button>Merge pull request</x-button>
            <x-button icon-only aria-label="More options"><span class="button-group__separator" aria-hidden="true"></span><x-icon path="sl.linear.alt-arrow-down" /></x-button>
        </x-button-group>
    </div>
<pre class="cd-code"><code>&lt;x-button-group&gt;
    &lt;x-button&gt;Merge pull request&lt;/x-button&gt;
    &lt;x-button icon-only aria-label="More options"&gt;
        &lt;span class="button-group__separator" aria-hidden="true"&gt;&lt;/span&gt;
        &lt;x-icon path="sl.linear.alt-arrow-down" /&gt;
    &lt;/x-button&gt;
&lt;/x-button-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Split & Segmented</h2>
    <div class="cd-example__stage" style="flex-wrap:wrap;gap:16px">
        <x-button-group>
            <x-button type="tertiary"><x-icon path="tb.outline.git-fork" /> Fork <x-chip type="accent" soft size="sm">24</x-chip></x-button>
            <x-button type="tertiary" icon-only><span class="button-group__separator" aria-hidden="true"></span><x-icon path="sl.linear.alt-arrow-down" /></x-button>
        </x-button-group>
        <x-button-group>
            <x-button type="tertiary" icon-only><x-icon path="sl.linear.qr-code" /></x-button>
            <x-button type="tertiary"><span class="button-group__separator" aria-hidden="true"></span>Scan to pay</x-button>
        </x-button-group>
        <x-button-group>
            <x-button type="tertiary"><x-icon path="sl.linear.like" /> 2.4K</x-button>
            <x-button type="tertiary" icon-only><span class="button-group__separator" aria-hidden="true"></span><x-icon path="sl.linear.dislike" /></x-button>
        </x-button-group>
        <x-button-group>
            <x-button type="tertiary"><x-icon path="sl.linear.pin" /> Pinned</x-button>
            <x-button type="tertiary" icon-only><span class="button-group__separator" aria-hidden="true"></span><x-icon path="sl.linear.alt-arrow-down" /></x-button>
        </x-button-group>
    </div>
<pre class="cd-code"><code>&lt;x-button-group&gt;
    &lt;x-button type="tertiary"&gt;&lt;x-icon path="tb.outline.git-fork" /&gt; Fork &lt;x-chip type="accent" soft size="sm"&gt;24&lt;/x-chip&gt;&lt;/x-button&gt;
    &lt;x-button type="tertiary" icon-only&gt;&lt;span class="button-group__separator" aria-hidden="true"&gt;&lt;/span&gt;&lt;x-icon path="sl.linear.alt-arrow-down" /&gt;&lt;/x-button&gt;
&lt;/x-button-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Without Separator</h2>
    <div class="cd-example__stage">
        <x-button-group>
            <x-button>First</x-button>
            <x-button>Second</x-button>
            <x-button>Third</x-button>
        </x-button-group>
    </div>
<pre class="cd-code"><code>&lt;x-button-group&gt;
    &lt;x-button&gt;First&lt;/x-button&gt;
    &lt;x-button&gt;Second&lt;/x-button&gt;
    &lt;x-button&gt;Third&lt;/x-button&gt;
&lt;/x-button-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Variants</h2>
    <div class="cd-example__stage" style="flex-direction:column;align-items:flex-start;gap:12px">
        @foreach(['primary' => null, 'secondary' => 'secondary', 'tertiary' => 'tertiary', 'outline' => 'outline', 'ghost' => 'ghost', 'danger' => 'danger'] as $label => $t)
        <x-button-group>
            <x-button :type="$t">First</x-button>
            <x-button :type="$t"><span class="button-group__separator" aria-hidden="true"></span>Second</x-button>
            <x-button :type="$t"><span class="button-group__separator" aria-hidden="true"></span>Third</x-button>
        </x-button-group>
        @endforeach
    </div>
<pre class="cd-code"><code>&lt;x-button-group&gt;
    &lt;x-button type="secondary"&gt;First&lt;/x-button&gt;
    &lt;x-button type="secondary"&gt;&lt;span class="button-group__separator" aria-hidden="true"&gt;&lt;/span&gt;Second&lt;/x-button&gt;
    &lt;x-button type="secondary"&gt;&lt;span class="button-group__separator" aria-hidden="true"&gt;&lt;/span&gt;Third&lt;/x-button&gt;
&lt;/x-button-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Sizes</h2>
    <div class="cd-example__stage" style="flex-direction:column;align-items:flex-start;gap:12px">
        @foreach(['sm', 'md', 'lg'] as $s)
        <x-button-group>
            <x-button type="secondary" :size="$s">First</x-button>
            <x-button type="secondary" :size="$s"><span class="button-group__separator" aria-hidden="true"></span>Second</x-button>
            <x-button type="secondary" :size="$s"><span class="button-group__separator" aria-hidden="true"></span>Third</x-button>
        </x-button-group>
        @endforeach
    </div>
<pre class="cd-code"><code>&lt;x-button-group&gt;
    &lt;x-button type="secondary" size="sm"&gt;First&lt;/x-button&gt;
    &lt;x-button type="secondary" size="sm"&gt;&lt;span class="button-group__separator" aria-hidden="true"&gt;&lt;/span&gt;Second&lt;/x-button&gt;
&lt;/x-button-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Icons</h2>
    <div class="cd-example__stage" style="flex-direction:column;align-items:flex-start;gap:16px">
        <x-button-group>
            <x-button type="secondary"><x-icon path="sl.linear.global" /> Search</x-button>
            <x-button type="secondary"><span class="button-group__separator" aria-hidden="true"></span><x-icon path="tb.outline.plus" /> Add</x-button>
            <x-button type="secondary"><span class="button-group__separator" aria-hidden="true"></span><x-icon path="sl.linear.trash-bin-minimalistic" /> Delete</x-button>
        </x-button-group>
        <x-button-group>
            <x-button type="tertiary" icon-only><x-icon path="sl.linear.global" /></x-button>
            <x-button type="tertiary" icon-only><span class="button-group__separator" aria-hidden="true"></span><x-icon path="tb.outline.plus" /></x-button>
            <x-button type="tertiary" icon-only><span class="button-group__separator" aria-hidden="true"></span><x-icon path="sl.linear.trash-bin-minimalistic" /></x-button>
        </x-button-group>
    </div>
<pre class="cd-code"><code>&lt;x-button-group&gt;
    &lt;x-button type="secondary"&gt;&lt;x-icon path="sl.linear.global" /&gt; Search&lt;/x-button&gt;
    &lt;x-button type="secondary"&gt;&lt;span class="button-group__separator" aria-hidden="true"&gt;&lt;/span&gt;&lt;x-icon path="tb.outline.plus" /&gt; Add&lt;/x-button&gt;
&lt;/x-button-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Orientation</h2>
    <div class="cd-example__stage" style="gap:32px;align-items:flex-start">
        <x-button-group>
            <x-button type="tertiary" icon-only><x-icon path="tb.outline.align-left" /></x-button>
            <x-button type="tertiary" icon-only><span class="button-group__separator" aria-hidden="true"></span><x-icon path="tb.outline.align-center" /></x-button>
            <x-button type="tertiary" icon-only><span class="button-group__separator" aria-hidden="true"></span><x-icon path="tb.outline.align-right" /></x-button>
            <x-button type="tertiary" icon-only><span class="button-group__separator" aria-hidden="true"></span><x-icon path="tb.outline.align-justified" /></x-button>
        </x-button-group>
        <x-button-group orientation="vertical">
            <x-button type="tertiary" icon-only><x-icon path="tb.outline.align-left" /></x-button>
            <x-button type="tertiary" icon-only><span class="button-group__separator" aria-hidden="true"></span><x-icon path="tb.outline.align-center" /></x-button>
            <x-button type="tertiary" icon-only><span class="button-group__separator" aria-hidden="true"></span><x-icon path="tb.outline.align-right" /></x-button>
            <x-button type="tertiary" icon-only><span class="button-group__separator" aria-hidden="true"></span><x-icon path="tb.outline.align-justified" /></x-button>
        </x-button-group>
    </div>
<pre class="cd-code"><code>&lt;x-button-group orientation="vertical"&gt;
    &lt;x-button type="tertiary" icon-only&gt;&lt;x-icon path="tb.outline.align-left" /&gt;&lt;/x-button&gt;
    &lt;x-button type="tertiary" icon-only&gt;&lt;span class="button-group__separator" aria-hidden="true"&gt;&lt;/span&gt;&lt;x-icon path="tb.outline.align-center" /&gt;&lt;/x-button&gt;
&lt;/x-button-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Full Width</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:400px;max-width:100%;display:flex;flex-direction:column;gap:12px">
            <x-button-group :full-width="true">
                <x-button type="secondary">First</x-button>
                <x-button type="secondary"><span class="button-group__separator" aria-hidden="true"></span>Second</x-button>
                <x-button type="secondary"><span class="button-group__separator" aria-hidden="true"></span>Third</x-button>
            </x-button-group>
            <x-button-group :full-width="true">
                <x-button type="secondary" icon-only><x-icon path="tb.outline.align-left" /></x-button>
                <x-button type="secondary" icon-only><span class="button-group__separator" aria-hidden="true"></span><x-icon path="tb.outline.align-center" /></x-button>
                <x-button type="secondary" icon-only><span class="button-group__separator" aria-hidden="true"></span><x-icon path="tb.outline.align-right" /></x-button>
            </x-button-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-button-group :full-width="true"&gt;
    &lt;x-button type="secondary"&gt;First&lt;/x-button&gt;
    &lt;x-button type="secondary"&gt;&lt;span class="button-group__separator" aria-hidden="true"&gt;&lt;/span&gt;Second&lt;/x-button&gt;
    &lt;x-button type="secondary"&gt;&lt;span class="button-group__separator" aria-hidden="true"&gt;&lt;/span&gt;Third&lt;/x-button&gt;
&lt;/x-button-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage" style="flex-direction:column;align-items:flex-start;gap:12px">
        <x-button-group>
            <x-button type="secondary" disabled>First</x-button>
            <x-button type="secondary" disabled><span class="button-group__separator" aria-hidden="true"></span>Second</x-button>
            <x-button type="secondary" disabled><span class="button-group__separator" aria-hidden="true"></span>Third</x-button>
        </x-button-group>
        <x-button-group>
            <x-button type="secondary" disabled>First</x-button>
            <x-button type="secondary" disabled><span class="button-group__separator" aria-hidden="true"></span>Second</x-button>
            <x-button type="secondary"><span class="button-group__separator" aria-hidden="true"></span>Third (enabled)</x-button>
        </x-button-group>
    </div>
<pre class="cd-code"><code>&lt;x-button-group&gt;
    &lt;x-button type="secondary" disabled&gt;First&lt;/x-button&gt;
    &lt;x-button type="secondary" disabled&gt;&lt;span class="button-group__separator" aria-hidden="true"&gt;&lt;/span&gt;Second&lt;/x-button&gt;
    &lt;x-button type="secondary"&gt;&lt;span class="button-group__separator" aria-hidden="true"&gt;&lt;/span&gt;Third (enabled)&lt;/x-button&gt;
&lt;/x-button-group&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>orientation</code></td><td><code>horizontal | vertical</code></td><td><code>horizontal</code></td><td>Stacking direction of the joined buttons</td></tr>
            <tr><td><code>fullWidth</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Stretch the group to fill its container; children share the width</td></tr>
        </tbody>
    </table>
    <p class="cd__lead" style="margin-top:16px">The group is layout-only. Set <code>type</code>, <code>size</code>, <code>disabled</code> and <code>icon-only</code> on each <code>&lt;x-button&gt;</code>. Place <code>&lt;span class="button-group__separator" aria-hidden="true"&gt;&lt;/span&gt;</code> as the first child of every button after the first to draw the divider.</p>
</div>
