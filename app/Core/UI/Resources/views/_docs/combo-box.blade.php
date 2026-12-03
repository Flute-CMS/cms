@php
    $animals = ['Aardvark', 'Cat', 'Dog', 'Kangaroo', 'Panda', 'Snake'];
@endphp
<p class="cd__lead">A combo box combines a text input with a listbox, letting users filter and pick a value from a set of options.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage">
        <div style="width:256px;max-width:100%">
            <x-combo-box name="animal" label="Favorite Animal" placeholder="Search animals..." :options="$animals" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-combo-box name="animal" label="Favorite Animal"
    placeholder="Search animals..."
    :options="['Aardvark', 'Cat', 'Dog', 'Kangaroo', 'Panda', 'Snake']" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Default Selected Value</h2>
    <div class="cd-example__stage">
        <div style="width:256px;max-width:100%">
            <x-combo-box name="animal-sel" label="Favorite Animal" placeholder="Search animals..." value="Cat" :options="$animals" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-combo-box name="animal" label="Favorite Animal"
    value="Cat" :options="$animals" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Description</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:256px;max-width:100%">
            <x-combo-box name="animal-desc" label="Favorite Animal" placeholder="Search animals..." :options="$animals" />
            <p style="margin-top:6px;font-size:13px;color:var(--muted-foreground,#71717a)">Search and select your favorite animal</p>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-combo-box name="animal" label="Favorite Animal"
    placeholder="Search animals..." :options="$animals" /&gt;
</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Sections</h2>
    <div class="cd-example__stage">
        <div style="width:256px;max-width:100%">
            <x-combo-box name="country" label="Country" placeholder="Search countries..." :options="['United States', 'Canada', 'Mexico', 'United Kingdom', 'France', 'Germany', 'Spain', 'Italy', 'Japan', 'China', 'India', 'South Korea']" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-combo-box name="country" label="Country"
    placeholder="Search countries..."
    :options="['United States', 'Canada', 'Mexico', 'United Kingdom', ...]" /&gt;
</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Disabled Options</h2>
    <div class="cd-example__stage">
        <div style="width:256px;max-width:100%">
            <x-combo-box name="animal-do" label="Animal" placeholder="Search animals..." :options="[
                'Dog',
                ['value' => 'Cat', 'label' => 'Cat', 'disabled' => true],
                'Bird',
                ['value' => 'Kangaroo', 'label' => 'Kangaroo', 'disabled' => true],
                'Elephant',
                'Tiger',
            ]" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-combo-box name="animal" label="Animal" :options="[
    'Dog',
    ['value' =&gt; 'Cat', 'label' =&gt; 'Cat', 'disabled' =&gt; true],
    'Bird',
    ['value' =&gt; 'Kangaroo', 'label' =&gt; 'Kangaroo', 'disabled' =&gt; true],
    'Elephant', 'Tiger',
]" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Required</h2>
    <div class="cd-example__stage">
        <div style="width:256px;max-width:100%">
            <x-combo-box name="animal-req" label="Favorite Animal" placeholder="Search animals..." required :options="$animals" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-combo-box name="animal" label="Favorite Animal" required
    placeholder="Search animals..." :options="$animals" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Invalid</h2>
    <div class="cd-example__stage">
        <div style="width:256px;max-width:100%">
            <x-combo-box name="animal-inv" label="Favorite Animal" placeholder="Search animals..." invalid :options="$animals" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-combo-box name="animal" label="Favorite Animal" invalid
    placeholder="Search animals..." :options="$animals" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage">
        <div style="width:256px;max-width:100%">
            <x-combo-box name="animal-dis" label="Favorite Animal" placeholder="Search animals..." value="Cat" disabled :options="$animals" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-combo-box name="animal" label="Favorite Animal"
    value="Cat" disabled :options="$animals" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Full Width</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:400px;max-width:100%">
            <x-combo-box name="animal-fw" label="Favorite Animal" placeholder="Search animals..." :options="$animals" style="width:100%" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;div style="width:400px"&gt;
    &lt;x-combo-box name="animal" label="Favorite Animal"
        placeholder="Search animals..." :options="$animals" style="width:100%" /&gt;
&lt;/div&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>''</code></td><td>Form field name; also seeds the generated id</td></tr>
            <tr><td><code>options</code></td><td><code>array</code></td><td><code>[]</code></td><td>List of strings, or <code>['value','label','disabled']</code> maps</td></tr>
            <tr><td><code>value</code></td><td><code>string</code></td><td><code>''</code></td><td>Selected / initial input value</td></tr>
            <tr><td><code>placeholder</code></td><td><code>string</code></td><td><code>Select</code></td><td>Input placeholder text</td></tr>
            <tr><td><code>label</code></td><td><code>string | null</code></td><td><code>null</code></td><td>Field label shown above the input</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Disable the whole field</td></tr>
            <tr><td><code>required</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Mark the field as required</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Apply the invalid/error styling</td></tr>
        </tbody>
    </table>
</div>
