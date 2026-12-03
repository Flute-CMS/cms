@php
    $states = ['florida' => 'Florida', 'delaware' => 'Delaware', 'california' => 'California', 'texas' => 'Texas', 'new-york' => 'New York', 'washington' => 'Washington'];
    $countries = ['usa' => 'United States', 'canada' => 'Canada', 'mexico' => 'Mexico', 'uk' => 'United Kingdom', 'france' => 'France', 'germany' => 'Germany'];
    $animals = ['cat' => 'Cat', 'dog' => 'Dog', 'bird' => 'Bird'];
    $visit = ['argentina' => 'Argentina', 'venezuela' => 'Venezuela', 'japan' => 'Japan', 'france' => 'France', 'italy' => 'Italy', 'spain' => 'Spain', 'thailand' => 'Thailand', 'new-zealand' => 'New Zealand', 'iceland' => 'Iceland'];
    $disAnimals = ['dog' => 'Dog', 'cat' => 'Cat', 'bird' => 'Bird', 'kangaroo' => 'Kangaroo', 'elephant' => 'Elephant', 'tiger' => 'Tiger'];
@endphp
<p class="cd__lead">A select lets the user choose one (or several) options from a popover list. Pass a keyed <code>options</code> array; the trigger, popover and list-box are rendered for you.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage">
        <div style="width:256px;max-width:100%"><x-fields.select label="State" placeholder="Select one" allow-empty :options="$states" /></div>
    </div>
<pre class="cd-code"><code>&lt;x-fields.select label="State" placeholder="Select one" allow-empty :options="$states" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Variants</h2>
    <div class="cd-example__stage">
        <div style="display:flex;flex-direction:column;gap:16px;width:256px;max-width:100%">
            <x-fields.select label="Primary variant" placeholder="Select one" allow-empty :options="['option1' => 'Option 1', 'option2' => 'Option 2']" />
            <x-fields.select variant="secondary" label="Secondary variant" placeholder="Select one" allow-empty :options="['option1' => 'Option 1', 'option2' => 'Option 2']" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-fields.select label="Primary variant" placeholder="Select one" :options="$opts" /&gt;
&lt;x-fields.select variant="secondary" label="Secondary variant" placeholder="Select one" :options="$opts" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Description</h2>
    <div class="cd-example__stage">
        <div style="width:256px;max-width:100%"><x-fields.select label="State" placeholder="Select one" allow-empty description="Select your state of residence" :options="$states" /></div>
    </div>
<pre class="cd-code"><code>&lt;x-fields.select label="State" placeholder="Select one"
    description="Select your state of residence" :options="$states" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage">
        <div style="width:256px;max-width:100%"><x-fields.select label="State" disabled value="california" :options="$states" /></div>
    </div>
<pre class="cd-code"><code>&lt;x-fields.select label="State" disabled value="california" :options="$states" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Full Width</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:400px;max-width:100%"><x-fields.select full-width label="Favorite Animal" placeholder="Select one" allow-empty :options="$animals" /></div>
    </div>
<pre class="cd-code"><code>&lt;x-fields.select full-width label="Favorite Animal" placeholder="Select one" :options="$animals" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Invalid</h2>
    <div class="cd-example__stage">
        <div style="width:256px;max-width:100%"><x-fields.select label="State" placeholder="Select one" allow-empty invalid :options="$states" /></div>
    </div>
<pre class="cd-code"><code>&lt;x-fields.select label="State" placeholder="Select one" invalid :options="$states" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Multiple Select</h2>
    <div class="cd-example__stage">
        <div style="width:256px;max-width:100%"><x-fields.select multiple label="Countries to Visit" :options="$visit" :value="['argentina', 'japan']" /></div>
    </div>
<pre class="cd-code"><code>&lt;x-fields.select multiple label="Countries to Visit"
    :options="$visit" :value="['argentina', 'japan']" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">On Surface</h2>
    <div class="cd-example__stage" style="display:block">
        <x-surface style="width:320px;max-width:100%;border-radius:24px;padding:24px">
            <div style="display:flex;flex-direction:column;gap:16px">
                <x-fields.select variant="secondary" label="State" placeholder="Select one" allow-empty :options="$states" />
                <x-fields.select variant="secondary" label="Country" placeholder="Select a country" allow-empty :options="$countries" />
            </div>
        </x-surface>
    </div>
<pre class="cd-code"><code>&lt;x-surface&gt;
    &lt;x-fields.select variant="secondary" label="State" placeholder="Select one" :options="$states" /&gt;
    &lt;x-fields.select variant="secondary" label="Country" placeholder="Select a country" :options="$countries" /&gt;
&lt;/x-surface&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>''</code></td><td>Field name submitted with the form</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td><code>''</code></td><td>Label rendered above the trigger</td></tr>
            <tr><td><code>options</code></td><td><code>array</code></td><td><code>[]</code></td><td>Keyed <code>value =&gt; label</code> map of choices</td></tr>
            <tr><td><code>value</code></td><td><code>string | array</code></td><td><code>''</code></td><td>Selected key(s); an array switches to multiple</td></tr>
            <tr><td><code>placeholder</code></td><td><code>string</code></td><td>—</td><td>Text shown when nothing is selected</td></tr>
            <tr><td><code>allowEmpty</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Add an empty placeholder option</td></tr>
            <tr><td><code>variant</code></td><td><code>primary | secondary</code></td><td><code>primary</code></td><td>Visual style variant</td></tr>
            <tr><td><code>fullWidth</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Stretch to the container width</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Disable the whole control</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Mark the field as invalid</td></tr>
            <tr><td><code>description</code></td><td><code>string</code></td><td>—</td><td>Helper text under the trigger</td></tr>
            <tr><td><code>native</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Force a native <code>&lt;select&gt;</code></td></tr>
            <tr><td><code>allowAdd</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Allow free-text entry via datalist</td></tr>
        </tbody>
    </table>
</div>
