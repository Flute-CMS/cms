<p class="cd__lead">A container that groups a set of controls — buttons, toggle groups and separators — into a single accessible bar.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage">
        <x-toolbar aria-label="Text formatting">
            <x-toggle-button-group aria-label="Text style" selectionMode="multiple">
                <x-toggle-button icon-only aria-label="Bold"><x-icon path="sl.linear.text-bold" /></x-toggle-button>
                <x-toggle-button icon-only aria-label="Italic"><x-icon path="sl.linear.text-italic" /></x-toggle-button>
                <x-toggle-button icon-only aria-label="Underline"><x-icon path="sl.linear.text-underline" /></x-toggle-button>
            </x-toggle-button-group>
            <x-separator orientation="vertical" />
            <x-button-group>
                <x-button icon-only type="tertiary" aria-label="Copy"><x-icon path="sl.linear.copy" /></x-button>
                <x-button icon-only type="tertiary" aria-label="Cut"><span class="button-group__separator" aria-hidden="true"></span><x-icon path="sl.linear.scissors" /></x-button>
            </x-button-group>
        </x-toolbar>
    </div>
<pre class="cd-code"><code>&lt;x-toolbar aria-label="Text formatting"&gt;
    &lt;x-toggle-button-group selectionMode="multiple"&gt;
        &lt;x-toggle-button icon-only&gt;&lt;x-icon path="sl.linear.text-bold" /&gt;&lt;/x-toggle-button&gt;
        &lt;x-toggle-button icon-only&gt;&lt;x-icon path="sl.linear.text-italic" /&gt;&lt;/x-toggle-button&gt;
        &lt;x-toggle-button icon-only&gt;&lt;x-icon path="sl.linear.text-underline" /&gt;&lt;/x-toggle-button&gt;
    &lt;/x-toggle-button-group&gt;
    &lt;x-separator orientation="vertical" /&gt;
    &lt;x-button-group&gt;
        &lt;x-button icon-only type="tertiary"&gt;&lt;x-icon path="sl.linear.copy" /&gt;&lt;/x-button&gt;
        &lt;x-button icon-only type="tertiary"&gt;&lt;x-icon path="sl.linear.scissors" /&gt;&lt;/x-button&gt;
    &lt;/x-button-group&gt;
&lt;/x-toolbar&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Vertical</h2>
    <div class="cd-example__stage">
        <x-toolbar vertical aria-label="Tools">
            <x-toggle-button-group orientation="vertical" aria-label="Text style" selectionMode="multiple">
                <x-toggle-button icon-only aria-label="Bold"><x-icon path="sl.linear.text-bold" /></x-toggle-button>
                <x-toggle-button icon-only aria-label="Italic"><x-icon path="sl.linear.text-italic" /></x-toggle-button>
                <x-toggle-button icon-only aria-label="Underline"><x-icon path="sl.linear.text-underline" /></x-toggle-button>
            </x-toggle-button-group>
            <x-separator orientation="horizontal" />
            <x-button-group orientation="vertical">
                <x-button icon-only type="tertiary" aria-label="Undo"><x-icon path="sl.linear.undo-left" /></x-button>
                <x-button icon-only type="tertiary" aria-label="Redo"><span class="button-group__separator" aria-hidden="true"></span><x-icon path="sl.linear.undo-right" /></x-button>
            </x-button-group>
        </x-toolbar>
    </div>
<pre class="cd-code"><code>&lt;x-toolbar vertical aria-label="Tools"&gt;
    &lt;x-toggle-button-group orientation="vertical" selectionMode="multiple"&gt;
        &lt;x-toggle-button icon-only&gt;&lt;x-icon path="sl.linear.text-bold" /&gt;&lt;/x-toggle-button&gt;
        &lt;x-toggle-button icon-only&gt;&lt;x-icon path="sl.linear.text-italic" /&gt;&lt;/x-toggle-button&gt;
        &lt;x-toggle-button icon-only&gt;&lt;x-icon path="sl.linear.text-underline" /&gt;&lt;/x-toggle-button&gt;
    &lt;/x-toggle-button-group&gt;
    &lt;x-separator orientation="horizontal" /&gt;
    &lt;x-button-group orientation="vertical"&gt;
        &lt;x-button icon-only type="tertiary"&gt;&lt;x-icon path="sl.linear.undo-left" /&gt;&lt;/x-button&gt;
        &lt;x-button icon-only type="tertiary"&gt;&lt;x-icon path="sl.linear.undo-right" /&gt;&lt;/x-button&gt;
    &lt;/x-button-group&gt;
&lt;/x-toolbar&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Button Group</h2>
    <div class="cd-example__stage">
        <x-toolbar aria-label="Editor toolbar">
            <x-button-group>
                <x-button type="tertiary"><x-icon path="sl.linear.undo-left" /> Undo</x-button>
                <x-button type="tertiary"><span class="button-group__separator" aria-hidden="true"></span><x-icon path="sl.linear.undo-right" /> Redo</x-button>
            </x-button-group>
            <x-separator orientation="vertical" />
            <x-toggle-button-group aria-label="Text style" selectionMode="multiple">
                <x-toggle-button icon-only aria-label="Bold"><x-icon path="sl.linear.text-bold" /></x-toggle-button>
                <x-toggle-button icon-only aria-label="Italic"><x-icon path="sl.linear.text-italic" /></x-toggle-button>
                <x-toggle-button icon-only aria-label="Underline"><x-icon path="sl.linear.text-underline" /></x-toggle-button>
            </x-toggle-button-group>
            <x-separator orientation="vertical" />
            <x-button-group>
                <x-button icon-only type="tertiary" aria-label="Align left"><x-icon path="tb.outline.align-left" /></x-button>
                <x-button icon-only type="tertiary" aria-label="Align center"><span class="button-group__separator" aria-hidden="true"></span><x-icon path="tb.outline.align-center" /></x-button>
                <x-button icon-only type="tertiary" aria-label="Align right"><span class="button-group__separator" aria-hidden="true"></span><x-icon path="tb.outline.align-right" /></x-button>
            </x-button-group>
        </x-toolbar>
    </div>
<pre class="cd-code"><code>&lt;x-toolbar aria-label="Editor toolbar"&gt;
    &lt;x-button-group&gt;
        &lt;x-button type="tertiary"&gt;&lt;x-icon path="sl.linear.undo-left" /&gt; Undo&lt;/x-button&gt;
        &lt;x-button type="tertiary"&gt;&lt;x-icon path="sl.linear.undo-right" /&gt; Redo&lt;/x-button&gt;
    &lt;/x-button-group&gt;
    &lt;x-separator orientation="vertical" /&gt;
    &lt;x-toggle-button-group selectionMode="multiple"&gt;
        &lt;x-toggle-button icon-only&gt;&lt;x-icon path="sl.linear.text-bold" /&gt;&lt;/x-toggle-button&gt;
        &lt;x-toggle-button icon-only&gt;&lt;x-icon path="sl.linear.text-italic" /&gt;&lt;/x-toggle-button&gt;
        &lt;x-toggle-button icon-only&gt;&lt;x-icon path="sl.linear.text-underline" /&gt;&lt;/x-toggle-button&gt;
    &lt;/x-toggle-button-group&gt;
    &lt;x-separator orientation="vertical" /&gt;
    &lt;x-button-group&gt;
        &lt;x-button icon-only type="tertiary"&gt;&lt;x-icon path="tb.outline.align-left" /&gt;&lt;/x-button&gt;
        &lt;x-button icon-only type="tertiary"&gt;&lt;x-icon path="tb.outline.align-center" /&gt;&lt;/x-button&gt;
        &lt;x-button icon-only type="tertiary"&gt;&lt;x-icon path="tb.outline.align-right" /&gt;&lt;/x-button&gt;
    &lt;/x-button-group&gt;
&lt;/x-toolbar&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Attached</h2>
    <div class="cd-example__stage">
        <x-toolbar attached aria-label="Text formatting">
            <x-toggle-button-group aria-label="Text style" selectionMode="multiple">
                <x-toggle-button icon-only aria-label="Bold"><x-icon path="sl.linear.text-bold" /></x-toggle-button>
                <x-toggle-button icon-only aria-label="Italic"><x-icon path="sl.linear.text-italic" /></x-toggle-button>
                <x-toggle-button icon-only aria-label="Underline"><x-icon path="sl.linear.text-underline" /></x-toggle-button>
            </x-toggle-button-group>
            <x-separator orientation="vertical" />
            <x-button-group>
                <x-button icon-only type="tertiary" aria-label="Copy"><x-icon path="sl.linear.copy" /></x-button>
                <x-button icon-only type="tertiary" aria-label="Cut"><span class="button-group__separator" aria-hidden="true"></span><x-icon path="sl.linear.scissors" /></x-button>
            </x-button-group>
        </x-toolbar>
    </div>
<pre class="cd-code"><code>&lt;x-toolbar attached aria-label="Text formatting"&gt;
    &lt;x-toggle-button-group selectionMode="multiple"&gt;
        &lt;x-toggle-button icon-only&gt;&lt;x-icon path="sl.linear.text-bold" /&gt;&lt;/x-toggle-button&gt;
        &lt;x-toggle-button icon-only&gt;&lt;x-icon path="sl.linear.text-italic" /&gt;&lt;/x-toggle-button&gt;
        &lt;x-toggle-button icon-only&gt;&lt;x-icon path="sl.linear.text-underline" /&gt;&lt;/x-toggle-button&gt;
    &lt;/x-toggle-button-group&gt;
    &lt;x-separator orientation="vertical" /&gt;
    &lt;x-button-group&gt;
        &lt;x-button icon-only type="tertiary"&gt;&lt;x-icon path="sl.linear.copy" /&gt;&lt;/x-button&gt;
        &lt;x-button icon-only type="tertiary"&gt;&lt;x-icon path="sl.linear.scissors" /&gt;&lt;/x-button&gt;
    &lt;/x-button-group&gt;
&lt;/x-toolbar&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>vertical</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Stack the toolbar contents vertically</td></tr>
            <tr><td><code>attached</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Render as a single seamless bar with attached edges</td></tr>
        </tbody>
    </table>
</div>
