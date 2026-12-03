<p class="cd__lead">A two-state button that stays pressed once toggled on. Clicking flips its selected state.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage"><x-toggle-button><x-icon path="sl.linear.heart" /> Like</x-toggle-button></div>
<pre class="cd-code"><code>&lt;x-toggle-button&gt;&lt;x-icon path="sl.linear.heart" /&gt; Like&lt;/x-toggle-button&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Variants</h2>
    <div class="cd-example__stage">
        <x-toggle-button><x-icon path="sl.linear.heart" /> Default</x-toggle-button>
        <x-toggle-button variant="ghost"><x-icon path="sl.linear.heart" /> Ghost</x-toggle-button>
    </div>
<pre class="cd-code"><code>&lt;x-toggle-button&gt;&lt;x-icon path="sl.linear.heart" /&gt; Default&lt;/x-toggle-button&gt;
&lt;x-toggle-button variant="ghost"&gt;&lt;x-icon path="sl.linear.heart" /&gt; Ghost&lt;/x-toggle-button&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Sizes</h2>
    <div class="cd-example__stage" style="flex-direction:column;align-items:flex-start;gap:24px">
        <div style="display:flex;align-items:center;gap:12px">
            <x-toggle-button size="sm"><x-icon path="sl.linear.heart" /> Small</x-toggle-button>
            <x-toggle-button size="md"><x-icon path="sl.linear.heart" /> Medium</x-toggle-button>
            <x-toggle-button size="lg"><x-icon path="sl.linear.heart" /> Large</x-toggle-button>
        </div>
        <div style="display:flex;align-items:center;gap:12px">
            <x-toggle-button icon-only size="sm" aria-label="Like"><x-icon path="sl.linear.heart" /></x-toggle-button>
            <x-toggle-button icon-only size="md" aria-label="Like"><x-icon path="sl.linear.heart" /></x-toggle-button>
            <x-toggle-button icon-only size="lg" aria-label="Like"><x-icon path="sl.linear.heart" /></x-toggle-button>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-toggle-button size="sm"&gt;&lt;x-icon path="sl.linear.heart" /&gt; Small&lt;/x-toggle-button&gt;
&lt;x-toggle-button size="md"&gt;&lt;x-icon path="sl.linear.heart" /&gt; Medium&lt;/x-toggle-button&gt;
&lt;x-toggle-button size="lg"&gt;&lt;x-icon path="sl.linear.heart" /&gt; Large&lt;/x-toggle-button&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Icon Only</h2>
    <div class="cd-example__stage">
        <x-toggle-button icon-only aria-label="Like"><x-icon path="sl.linear.heart" /></x-toggle-button>
        <x-toggle-button icon-only variant="ghost" aria-label="Bookmark"><x-icon path="sl.linear.bookmark" /></x-toggle-button>
    </div>
<pre class="cd-code"><code>&lt;x-toggle-button icon-only aria-label="Like"&gt;&lt;x-icon path="sl.linear.heart" /&gt;&lt;/x-toggle-button&gt;
&lt;x-toggle-button icon-only variant="ghost" aria-label="Bookmark"&gt;&lt;x-icon path="sl.linear.bookmark" /&gt;&lt;/x-toggle-button&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Selected</h2>
    <div class="cd-example__stage">
        <x-toggle-button><x-icon path="sl.linear.heart" /> Like</x-toggle-button>
        <x-toggle-button selected><x-icon path="sl.linear.heart" /> Liked</x-toggle-button>
    </div>
<pre class="cd-code"><code>&lt;x-toggle-button&gt;&lt;x-icon path="sl.linear.heart" /&gt; Like&lt;/x-toggle-button&gt;
&lt;x-toggle-button selected&gt;&lt;x-icon path="sl.linear.heart" /&gt; Liked&lt;/x-toggle-button&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage">
        <x-toggle-button disabled><x-icon path="sl.linear.heart" /> Like</x-toggle-button>
        <x-toggle-button selected disabled><x-icon path="sl.linear.heart" /> Like</x-toggle-button>
    </div>
<pre class="cd-code"><code>&lt;x-toggle-button disabled&gt;&lt;x-icon path="sl.linear.heart" /&gt; Like&lt;/x-toggle-button&gt;
&lt;x-toggle-button selected disabled&gt;&lt;x-icon path="sl.linear.heart" /&gt; Like&lt;/x-toggle-button&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>selected</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the button starts in the pressed state</td></tr>
            <tr><td><code>variant</code></td><td><code>default | ghost</code></td><td><code>default</code></td><td>Visual style variant</td></tr>
            <tr><td><code>size</code></td><td><code>sm | md | lg</code></td><td><code>md</code></td><td>Size of the button</td></tr>
            <tr><td><code>iconOnly</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Button contains only an icon</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the button is disabled</td></tr>
            <tr><td><code>name</code></td><td><code>string</code></td><td>—</td><td>Emit a hidden input under this name carrying the value when selected</td></tr>
            <tr><td><code>value</code></td><td><code>string</code></td><td><code>1</code></td><td>Value submitted when the button is selected</td></tr>
        </tbody>
    </table>
</div>
