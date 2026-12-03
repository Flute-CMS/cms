@php
    $states = [
        ['value' => 'florida', 'label' => 'Florida'],
        ['value' => 'delaware', 'label' => 'Delaware'],
        ['value' => 'california', 'label' => 'California'],
        ['value' => 'texas', 'label' => 'Texas'],
        ['value' => 'new-york', 'label' => 'New York'],
        ['value' => 'washington', 'label' => 'Washington'],
    ];
@endphp
<p class="cd__lead">A combo box that lets users filter a list of options and pick a single value by typing.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage">
        <x-autocomplete overlay name="state" placeholder="Search states" :options="$states" style="width:256px" />
    </div>
<pre class="cd-code"><code>&lt;x-autocomplete overlay name="state" placeholder="Search states" :options="$states" /&gt;

$states = [
    ['value' =&gt; 'florida', 'label' =&gt; 'Florida'],
    ['value' =&gt; 'texas', 'label' =&gt; 'Texas'],
    // ...
];</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Native (datalist)</h2>
    <div class="cd-example__stage">
        <x-autocomplete name="state-native" placeholder="Type a state" :options="$states" style="width:256px" />
    </div>
<pre class="cd-code"><code>&lt;x-autocomplete name="state-native" placeholder="Type a state" :options="$states" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Preselected Value</h2>
    <div class="cd-example__stage">
        <x-autocomplete overlay name="state-preset" value="texas" placeholder="Search states" :options="$states" style="width:256px" />
    </div>
<pre class="cd-code"><code>&lt;x-autocomplete overlay name="state" value="texas" :options="$states" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Disabled Options</h2>
    <div class="cd-example__stage">
        <x-autocomplete overlay name="state-disabled-opts" placeholder="Search states" style="width:256px" :options="[
            ['value' => 'florida', 'label' => 'Florida'],
            ['value' => 'delaware', 'label' => 'Delaware', 'disabled' => true],
            ['value' => 'california', 'label' => 'California'],
            ['value' => 'texas', 'label' => 'Texas', 'disabled' => true],
            ['value' => 'new-york', 'label' => 'New York'],
        ]" />
    </div>
<pre class="cd-code"><code>&lt;x-autocomplete overlay name="state" :options="[
    ['value' =&gt; 'florida', 'label' =&gt; 'Florida'],
    ['value' =&gt; 'delaware', 'label' =&gt; 'Delaware', 'disabled' =&gt; true],
    ['value' =&gt; 'california', 'label' =&gt; 'California'],
]" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage">
        <x-autocomplete overlay disabled name="state-off" value="florida" placeholder="Search states" :options="$states" style="width:256px" />
    </div>
<pre class="cd-code"><code>&lt;x-autocomplete overlay disabled value="florida" :options="$states" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Required</h2>
    <div class="cd-example__stage">
        <x-autocomplete overlay required name="state-required" placeholder="Search states" :options="$states" style="width:256px" />
    </div>
<pre class="cd-code"><code>&lt;x-autocomplete overlay required name="state" :options="$states" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Invalid</h2>
    <div class="cd-example__stage">
        <x-autocomplete overlay invalid name="state-invalid" placeholder="Search states" :options="$states" style="width:256px" />
    </div>
<pre class="cd-code"><code>&lt;x-autocomplete overlay invalid :options="$states" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Full Width</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:100%">
            <x-autocomplete overlay name="state-full" placeholder="Search states" :options="$states" style="width:100%" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-autocomplete overlay name="state" :options="$states" style="width:100%" /&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>''</code></td><td>Form field name (also seeds the element id)</td></tr>
            <tr><td><code>options</code></td><td><code>array</code></td><td><code>[]</code></td><td>List of scalars or <code>['value','label','disabled']</code> maps</td></tr>
            <tr><td><code>value</code></td><td><code>string</code></td><td><code>''</code></td><td>Preselected value</td></tr>
            <tr><td><code>placeholder</code></td><td><code>string</code></td><td><code>Select</code></td><td>Placeholder text</td></tr>
            <tr><td><code>overlay</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Use the styled popover listbox instead of the native datalist</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Disable the field</td></tr>
            <tr><td><code>required</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Mark the field as required</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Apply the invalid/error styling</td></tr>
        </tbody>
    </table>
</div>
