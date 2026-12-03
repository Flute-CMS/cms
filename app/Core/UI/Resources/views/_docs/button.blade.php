<p class="cd__lead">A clickable button component with multiple variants and states.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage"><x-button>Click me</x-button></div>
<pre class="cd-code"><code>&lt;x-button&gt;Click me&lt;/x-button&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Variants</h2>
    <div class="cd-example__stage">
        <x-button>Primary</x-button>
        <x-button type="secondary">Secondary</x-button>
        <x-button type="tertiary">Tertiary</x-button>
        <x-button type="outline">Outline</x-button>
        <x-button type="ghost">Ghost</x-button>
        <x-button type="danger">Danger</x-button>
        <x-button type="danger-soft">Danger Soft</x-button>
    </div>
<pre class="cd-code"><code>&lt;x-button&gt;Primary&lt;/x-button&gt;
&lt;x-button type="secondary"&gt;Secondary&lt;/x-button&gt;
&lt;x-button type="tertiary"&gt;Tertiary&lt;/x-button&gt;
&lt;x-button type="outline"&gt;Outline&lt;/x-button&gt;
&lt;x-button type="ghost"&gt;Ghost&lt;/x-button&gt;
&lt;x-button type="danger"&gt;Danger&lt;/x-button&gt;
&lt;x-button type="danger-soft"&gt;Danger Soft&lt;/x-button&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Icons</h2>
    <div class="cd-example__stage">
        <x-button><x-icon path="sl.linear.global" /> Search</x-button>
        <x-button type="secondary"><x-icon path="tb.outline.plus" /> Add Member</x-button>
        <x-button type="tertiary"><x-icon path="sl.linear.letter" /> Email</x-button>
        <x-button type="danger"><x-icon path="sl.linear.trash-bin-minimalistic" /> Delete</x-button>
    </div>
<pre class="cd-code"><code>&lt;x-button&gt;&lt;x-icon path="sl.linear.global" /&gt; Search&lt;/x-button&gt;
&lt;x-button type="secondary"&gt;&lt;x-icon path="tb.outline.plus" /&gt; Add Member&lt;/x-button&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Icon Only</h2>
    <div class="cd-example__stage">
        <x-button icon-only type="tertiary"><x-icon path="sl.linear.menu-dots" /></x-button>
        <x-button icon-only type="secondary"><x-icon path="sl.linear.settings" /></x-button>
        <x-button icon-only type="danger"><x-icon path="sl.linear.trash-bin-minimalistic" /></x-button>
    </div>
<pre class="cd-code"><code>&lt;x-button icon-only type="secondary"&gt;&lt;x-icon path="sl.linear.settings" /&gt;&lt;/x-button&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Loading</h2>
    <div class="cd-example__stage"><x-button loading>Uploading...</x-button></div>
<pre class="cd-code"><code>&lt;x-button loading&gt;Uploading...&lt;/x-button&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Sizes</h2>
    <div class="cd-example__stage">
        <x-button size="sm">Small</x-button>
        <x-button size="md">Medium</x-button>
        <x-button size="lg">Large</x-button>
    </div>
<pre class="cd-code"><code>&lt;x-button size="sm"&gt;Small&lt;/x-button&gt;
&lt;x-button size="md"&gt;Medium&lt;/x-button&gt;
&lt;x-button size="lg"&gt;Large&lt;/x-button&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Full Width</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:400px;max-width:100%;display:flex;flex-direction:column;gap:12px">
            <x-button block>Primary Button</x-button>
            <x-button block><x-icon path="tb.outline.plus" /> With Icon</x-button>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-button block&gt;Primary Button&lt;/x-button&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled State</h2>
    <div class="cd-example__stage">
        <x-button disabled>Primary</x-button>
        <x-button disabled type="secondary">Secondary</x-button>
        <x-button disabled type="tertiary">Tertiary</x-button>
        <x-button disabled type="outline">Outline</x-button>
        <x-button disabled type="ghost">Ghost</x-button>
        <x-button disabled type="danger">Danger</x-button>
    </div>
<pre class="cd-code"><code>&lt;x-button disabled&gt;Primary&lt;/x-button&gt;
&lt;x-button disabled type="secondary"&gt;Secondary&lt;/x-button&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Social Buttons</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:320px;max-width:100%;display:flex;flex-direction:column;gap:12px">
            <x-button block type="tertiary"><x-icon path="si.google" /> Sign in with Google</x-button>
            <x-button block type="tertiary"><x-icon path="si.github" /> Sign in with GitHub</x-button>
            <x-button block type="tertiary"><x-icon path="sl.linear.smartphone" /> Sign in with device</x-button>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-button block type="tertiary"&gt;&lt;x-icon path="si.google" /&gt; Sign in with Google&lt;/x-button&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>type</code></td><td><code>primary | secondary | tertiary | outline | ghost | danger | danger-soft</code></td><td><code>primary</code></td><td>Visual style variant</td></tr>
            <tr><td><code>size</code></td><td><code>sm | md | lg</code></td><td><code>md</code></td><td>Size of the button</td></tr>
            <tr><td><code>block</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Take full width of the container</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the button is disabled</td></tr>
            <tr><td><code>loading</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Show a pending spinner</td></tr>
            <tr><td><code>iconOnly</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Button contains only an icon</td></tr>
            <tr><td><code>href</code></td><td><code>string</code></td><td>—</td><td>Render as a link to this URL</td></tr>
            <tr><td><code>submit</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Native submit button</td></tr>
        </tbody>
    </table>
</div>
