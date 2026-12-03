<p class="cd__lead">A set of toggle buttons that share a selection state, wired together into a single control.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage">
        <x-toggle-button-group selectionMode="multiple">
            <x-toggle-button icon-only aria-label="Bold"><x-icon path="sl.linear.text-bold" /></x-toggle-button>
            <x-toggle-button icon-only aria-label="Italic"><x-icon path="sl.linear.text-italic" /></x-toggle-button>
            <x-toggle-button icon-only aria-label="Underline"><x-icon path="sl.linear.text-underline" /></x-toggle-button>
            <x-toggle-button icon-only aria-label="Strikethrough"><x-icon path="sl.linear.text-cross" /></x-toggle-button>
        </x-toggle-button-group>
    </div>
<pre class="cd-code"><code>&lt;x-toggle-button-group selectionMode="multiple"&gt;
    &lt;x-toggle-button icon-only aria-label="Bold"&gt;&lt;x-icon path="sl.linear.text-bold" /&gt;&lt;/x-toggle-button&gt;
    &lt;x-toggle-button icon-only aria-label="Italic"&gt;&lt;x-icon path="sl.linear.text-italic" /&gt;&lt;/x-toggle-button&gt;
    &lt;x-toggle-button icon-only aria-label="Underline"&gt;&lt;x-icon path="sl.linear.text-underline" /&gt;&lt;/x-toggle-button&gt;
    &lt;x-toggle-button icon-only aria-label="Strikethrough"&gt;&lt;x-icon path="sl.linear.text-cross" /&gt;&lt;/x-toggle-button&gt;
&lt;/x-toggle-button-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Selection Mode</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:24px">
            <div style="display:flex;flex-direction:column;gap:8px">
                <span style="font-size:13px;opacity:.6">Single selection</span>
                <x-toggle-button-group selectionMode="single">
                    <x-toggle-button selected><x-icon path="tb.outline.align-left" /> Left</x-toggle-button>
                    <x-toggle-button><x-icon path="tb.outline.align-center" /> Center</x-toggle-button>
                    <x-toggle-button><x-icon path="tb.outline.align-right" /> Right</x-toggle-button>
                </x-toggle-button-group>
            </div>
            <div style="display:flex;flex-direction:column;gap:8px">
                <span style="font-size:13px;opacity:.6">Multiple selection</span>
                <x-toggle-button-group selectionMode="multiple">
                    <x-toggle-button selected icon-only aria-label="Bold"><x-icon path="sl.linear.text-bold" /></x-toggle-button>
                    <x-toggle-button icon-only aria-label="Italic"><x-icon path="sl.linear.text-italic" /></x-toggle-button>
                    <x-toggle-button selected icon-only aria-label="Underline"><x-icon path="sl.linear.text-underline" /></x-toggle-button>
                    <x-toggle-button icon-only aria-label="Strikethrough"><x-icon path="sl.linear.text-cross" /></x-toggle-button>
                </x-toggle-button-group>
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-toggle-button-group selectionMode="single"&gt;
    &lt;x-toggle-button selected&gt;&lt;x-icon path="tb.outline.align-left" /&gt; Left&lt;/x-toggle-button&gt;
    &lt;x-toggle-button&gt;&lt;x-icon path="tb.outline.align-center" /&gt; Center&lt;/x-toggle-button&gt;
    &lt;x-toggle-button&gt;&lt;x-icon path="tb.outline.align-right" /&gt; Right&lt;/x-toggle-button&gt;
&lt;/x-toggle-button-group&gt;

&lt;x-toggle-button-group selectionMode="multiple"&gt;
    &lt;x-toggle-button selected icon-only&gt;&lt;x-icon path="sl.linear.text-bold" /&gt;&lt;/x-toggle-button&gt;
    &lt;x-toggle-button icon-only&gt;&lt;x-icon path="sl.linear.text-italic" /&gt;&lt;/x-toggle-button&gt;
&lt;/x-toggle-button-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Sizes</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:24px">
            @foreach(['sm' => 'Small', 'md' => 'Medium (default)', 'lg' => 'Large'] as $sz => $label)
            <div style="display:flex;flex-direction:column;gap:8px">
                <span style="font-size:13px;opacity:.6">{{ $label }}</span>
                <x-toggle-button-group selectionMode="multiple">
                    <x-toggle-button size="{{ $sz }}" icon-only aria-label="Bold"><x-icon path="sl.linear.text-bold" /></x-toggle-button>
                    <x-toggle-button size="{{ $sz }}" icon-only aria-label="Italic"><x-icon path="sl.linear.text-italic" /></x-toggle-button>
                    <x-toggle-button size="{{ $sz }}" icon-only aria-label="Underline"><x-icon path="sl.linear.text-underline" /></x-toggle-button>
                    <x-toggle-button size="{{ $sz }}" icon-only aria-label="Strikethrough"><x-icon path="sl.linear.text-cross" /></x-toggle-button>
                </x-toggle-button-group>
            </div>
            @endforeach
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-toggle-button-group selectionMode="multiple"&gt;
    &lt;x-toggle-button size="sm" icon-only&gt;&lt;x-icon path="sl.linear.text-bold" /&gt;&lt;/x-toggle-button&gt;
    ...
&lt;/x-toggle-button-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Orientation</h2>
    <div class="cd-example__stage" style="align-items:flex-start;gap:48px">
        <div style="display:flex;flex-direction:column;gap:8px">
            <span style="font-size:13px;opacity:.6">Horizontal</span>
            <x-toggle-button-group orientation="horizontal" selectionMode="multiple">
                <x-toggle-button icon-only aria-label="Bold"><x-icon path="sl.linear.text-bold" /></x-toggle-button>
                <x-toggle-button icon-only aria-label="Italic"><x-icon path="sl.linear.text-italic" /></x-toggle-button>
                <x-toggle-button icon-only aria-label="Underline"><x-icon path="sl.linear.text-underline" /></x-toggle-button>
            </x-toggle-button-group>
        </div>
        <div style="display:flex;flex-direction:column;gap:8px">
            <span style="font-size:13px;opacity:.6">Vertical</span>
            <x-toggle-button-group orientation="vertical" selectionMode="multiple">
                <x-toggle-button icon-only aria-label="Bold"><x-icon path="sl.linear.text-bold" /></x-toggle-button>
                <x-toggle-button icon-only aria-label="Italic"><x-icon path="sl.linear.text-italic" /></x-toggle-button>
                <x-toggle-button icon-only aria-label="Underline"><x-icon path="sl.linear.text-underline" /></x-toggle-button>
            </x-toggle-button-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-toggle-button-group orientation="horizontal" selectionMode="multiple"&gt; ... &lt;/x-toggle-button-group&gt;
&lt;x-toggle-button-group orientation="vertical" selectionMode="multiple"&gt; ... &lt;/x-toggle-button-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Full Width</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:100%;max-width:28rem;display:flex;flex-direction:column;gap:12px">
            <x-toggle-button-group fullWidth selectionMode="multiple">
                <x-toggle-button icon-only aria-label="Bold"><x-icon path="sl.linear.text-bold" /></x-toggle-button>
                <x-toggle-button icon-only aria-label="Italic"><x-icon path="sl.linear.text-italic" /></x-toggle-button>
                <x-toggle-button icon-only aria-label="Underline"><x-icon path="sl.linear.text-underline" /></x-toggle-button>
                <x-toggle-button icon-only aria-label="Strikethrough"><x-icon path="sl.linear.text-cross" /></x-toggle-button>
            </x-toggle-button-group>
            <x-toggle-button-group fullWidth selectionMode="single">
                <x-toggle-button><x-icon path="tb.outline.align-left" /> Left</x-toggle-button>
                <x-toggle-button><x-icon path="tb.outline.align-center" /> Center</x-toggle-button>
                <x-toggle-button><x-icon path="tb.outline.align-right" /> Right</x-toggle-button>
            </x-toggle-button-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-toggle-button-group fullWidth selectionMode="multiple"&gt; ... &lt;/x-toggle-button-group&gt;
&lt;x-toggle-button-group fullWidth selectionMode="single"&gt; ... &lt;/x-toggle-button-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Attached &amp; Detached</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:24px">
            <div style="display:flex;flex-direction:column;gap:8px">
                <span style="font-size:13px;opacity:.6">Attached (default)</span>
                <x-toggle-button-group selectionMode="multiple">
                    <x-toggle-button icon-only aria-label="Bold"><x-icon path="sl.linear.text-bold" /></x-toggle-button>
                    <x-toggle-button icon-only aria-label="Italic"><x-icon path="sl.linear.text-italic" /></x-toggle-button>
                    <x-toggle-button icon-only aria-label="Underline"><x-icon path="sl.linear.text-underline" /></x-toggle-button>
                    <x-toggle-button icon-only aria-label="Strikethrough"><x-icon path="sl.linear.text-cross" /></x-toggle-button>
                </x-toggle-button-group>
            </div>
            <div style="display:flex;flex-direction:column;gap:8px">
                <span style="font-size:13px;opacity:.6">Detached</span>
                <x-toggle-button-group detached selectionMode="multiple">
                    <x-toggle-button icon-only aria-label="Bold"><x-icon path="sl.linear.text-bold" /></x-toggle-button>
                    <x-toggle-button icon-only aria-label="Italic"><x-icon path="sl.linear.text-italic" /></x-toggle-button>
                    <x-toggle-button icon-only aria-label="Underline"><x-icon path="sl.linear.text-underline" /></x-toggle-button>
                    <x-toggle-button icon-only aria-label="Strikethrough"><x-icon path="sl.linear.text-cross" /></x-toggle-button>
                </x-toggle-button-group>
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-toggle-button-group selectionMode="multiple"&gt; ... &lt;/x-toggle-button-group&gt;
&lt;x-toggle-button-group detached selectionMode="multiple"&gt; ... &lt;/x-toggle-button-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:24px">
            <div style="display:flex;flex-direction:column;gap:8px">
                <span style="font-size:13px;opacity:.6">All buttons disabled</span>
                <x-toggle-button-group disabled selectionMode="multiple">
                    <x-toggle-button disabled icon-only aria-label="Bold"><x-icon path="sl.linear.text-bold" /></x-toggle-button>
                    <x-toggle-button disabled icon-only aria-label="Italic"><x-icon path="sl.linear.text-italic" /></x-toggle-button>
                    <x-toggle-button disabled icon-only aria-label="Underline"><x-icon path="sl.linear.text-underline" /></x-toggle-button>
                </x-toggle-button-group>
            </div>
            <div style="display:flex;flex-direction:column;gap:8px">
                <span style="font-size:13px;opacity:.6">Individual button disabled</span>
                <x-toggle-button-group selectionMode="multiple">
                    <x-toggle-button icon-only aria-label="Bold"><x-icon path="sl.linear.text-bold" /></x-toggle-button>
                    <x-toggle-button disabled icon-only aria-label="Italic"><x-icon path="sl.linear.text-italic" /></x-toggle-button>
                    <x-toggle-button icon-only aria-label="Underline"><x-icon path="sl.linear.text-underline" /></x-toggle-button>
                </x-toggle-button-group>
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-toggle-button-group disabled selectionMode="multiple"&gt; ... &lt;/x-toggle-button-group&gt;

&lt;x-toggle-button-group selectionMode="multiple"&gt;
    &lt;x-toggle-button icon-only&gt;...&lt;/x-toggle-button&gt;
    &lt;x-toggle-button disabled icon-only&gt;...&lt;/x-toggle-button&gt;
&lt;/x-toggle-button-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Default Selected</h2>
    <div class="cd-example__stage">
        <x-toggle-button-group selectionMode="multiple">
            <x-toggle-button selected icon-only aria-label="Bold"><x-icon path="sl.linear.text-bold" /></x-toggle-button>
            <x-toggle-button icon-only aria-label="Italic"><x-icon path="sl.linear.text-italic" /></x-toggle-button>
            <x-toggle-button icon-only aria-label="Underline"><x-icon path="sl.linear.text-underline" /></x-toggle-button>
            <x-toggle-button icon-only aria-label="Strikethrough"><x-icon path="sl.linear.text-cross" /></x-toggle-button>
        </x-toggle-button-group>
    </div>
<pre class="cd-code"><code>&lt;x-toggle-button-group selectionMode="multiple"&gt;
    &lt;x-toggle-button selected icon-only&gt;&lt;x-icon path="sl.linear.text-bold" /&gt;&lt;/x-toggle-button&gt;
    &lt;x-toggle-button icon-only&gt;&lt;x-icon path="sl.linear.text-italic" /&gt;&lt;/x-toggle-button&gt;
&lt;/x-toggle-button-group&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <h3 style="margin:8px 0;font-size:14px;opacity:.7">&lt;x-toggle-button-group&gt;</h3>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>selectionMode</code></td><td><code>single | multiple</code></td><td><code>single</code></td><td>How many buttons can be pressed at once</td></tr>
            <tr><td><code>orientation</code></td><td><code>horizontal | vertical</code></td><td><code>horizontal</code></td><td>Layout direction of the group</td></tr>
            <tr><td><code>detached</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Space the buttons apart instead of joining their edges</td></tr>
            <tr><td><code>fullWidth</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Stretch the group to fill its container</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Disable the whole group</td></tr>
            <tr><td><code>required</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Require a selection when submitted in a form</td></tr>
            <tr><td><code>name</code></td><td><code>string</code></td><td>—</td><td>Form field name for submitting selected values</td></tr>
        </tbody>
    </table>
    <h3 style="margin:16px 0 8px;font-size:14px;opacity:.7">&lt;x-toggle-button&gt;</h3>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>selected</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the button starts pressed</td></tr>
            <tr><td><code>size</code></td><td><code>sm | md | lg</code></td><td><code>md</code></td><td>Size of the button</td></tr>
            <tr><td><code>variant</code></td><td><code>default | ghost</code></td><td><code>default</code></td><td>Visual style variant</td></tr>
            <tr><td><code>iconOnly</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Button contains only an icon</td></tr>
            <tr><td><code>value</code></td><td><code>string</code></td><td><code>1</code></td><td>Submitted value when pressed</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether this button is disabled</td></tr>
        </tbody>
    </table>
</div>
