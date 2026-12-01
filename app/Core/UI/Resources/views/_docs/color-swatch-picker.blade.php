@php
    $colors = ['#F43F5E', '#D946EF', '#8B5CF6', '#3B82F6', '#06B6D4', '#10B981', '#84CC16'];
@endphp
<p class="cd__lead">A radio group of color swatches for picking a single color from a preset palette.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage">
        <x-color-swatch-picker name="basic" :colors="$colors" />
    </div>
<pre class="cd-code"><code>@php $colors = ['#F43F5E', '#D946EF', '#8B5CF6', '#3B82F6', '#06B6D4', '#10B981', '#84CC16']; @endphp
&lt;x-color-swatch-picker name="favorite" :colors="$colors" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Default Value</h2>
    <div class="cd-example__stage">
        <x-color-swatch-picker name="default-value" :colors="$colors" value="#8B5CF6" />
    </div>
<pre class="cd-code"><code>&lt;x-color-swatch-picker name="brand" :colors="$colors" value="#8B5CF6" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Variants</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:24px">
            <div style="display:flex;flex-direction:column;gap:8px">
                <span class="cd-muted">Circle (default)</span>
                <x-color-swatch-picker name="shape-circle" :colors="$colors" shape="circle" />
            </div>
            <div style="display:flex;flex-direction:column;gap:8px">
                <span class="cd-muted">Square</span>
                <x-color-swatch-picker name="shape-square" :colors="$colors" shape="square" />
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-color-swatch-picker :colors="$colors" shape="circle" /&gt;
&lt;x-color-swatch-picker :colors="$colors" shape="square" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Sizes</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:24px">
            @foreach(['xs', 'sm', 'md', 'lg', 'xl'] as $s)
            <div style="display:flex;align-items:center;gap:16px">
                <span class="cd-muted" style="width:32px">{{ $s }}</span>
                <x-color-swatch-picker name="size-{{ $s }}" :colors="$colors" :size="$s" />
            </div>
            @endforeach
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-color-swatch-picker :colors="$colors" size="xs" /&gt;
&lt;x-color-swatch-picker :colors="$colors" size="sm" /&gt;
&lt;x-color-swatch-picker :colors="$colors" size="md" /&gt;
&lt;x-color-swatch-picker :colors="$colors" size="lg" /&gt;
&lt;x-color-swatch-picker :colors="$colors" size="xl" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Stack Layout</h2>
    <div class="cd-example__stage">
        <x-color-swatch-picker name="stack" :colors="$colors" class="color-swatch-picker--stack" value="#3B82F6" />
    </div>
<pre class="cd-code"><code>&lt;x-color-swatch-picker :colors="$colors" class="color-swatch-picker--stack" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage">
        <x-color-swatch-picker name="disabled" :colors="$colors" value="#F43F5E" disabled />
    </div>
<pre class="cd-code"><code>&lt;x-color-swatch-picker :colors="$colors" value="#F43F5E" disabled /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Read Only</h2>
    <div class="cd-example__stage">
        <x-color-swatch-picker name="read-only" :colors="$colors" value="#10B981" readOnly />
    </div>
<pre class="cd-code"><code>&lt;x-color-swatch-picker :colors="$colors" value="#10B981" readOnly /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Invalid</h2>
    <div class="cd-example__stage">
        <x-color-swatch-picker name="invalid" :colors="$colors" invalid error="Please pick a color" />
    </div>
<pre class="cd-code"><code>&lt;x-color-swatch-picker :colors="$colors" invalid error="Please pick a color" /&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>colors</code></td><td><code>array</code></td><td><code>[]</code></td><td>Palette entries; each item is a hex string or <code>['value' =&gt; '#hex', 'label' =&gt; '…']</code></td></tr>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>''</code></td><td>Form field name for the underlying radio group</td></tr>
            <tr><td><code>value</code></td><td><code>string</code></td><td><code>''</code></td><td>Currently selected hex color</td></tr>
            <tr><td><code>size</code></td><td><code>xs | sm | md | lg | xl</code></td><td><code>md</code></td><td>Swatch size</td></tr>
            <tr><td><code>shape</code></td><td><code>circle | square</code></td><td><code>circle</code></td><td>Swatch shape</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Disable the whole group</td></tr>
            <tr><td><code>readOnly</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Render the selection without allowing changes</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Mark the group as invalid</td></tr>
            <tr><td><code>error</code></td><td><code>string</code></td><td><code>null</code></td><td>Error message (also flags invalid)</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td><code>Choose color</code></td><td>Accessible group label</td></tr>
        </tbody>
    </table>
</div>
