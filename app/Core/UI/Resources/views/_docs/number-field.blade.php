<p class="cd__lead">A numeric input with increment and decrement steppers, labels, descriptions and validation states.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Basic</h2>
    <div class="cd-example__stage">
        <x-number-field name="width" label="Width" value="1024" min="0" style="width:16rem;max-width:100%" />
    </div>
<pre class="cd-code"><code>&lt;x-number-field name="width" label="Width" value="1024" min="0" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Variants</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:1rem;max-width:16rem">
            <x-number-field name="primary-width" variant="primary" label="Primary variant" value="100" min="0" />
            <x-number-field name="secondary-width" variant="secondary" label="Secondary variant" value="100" min="0" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-number-field variant="primary" label="Primary variant" value="100" min="0" /&gt;
&lt;x-number-field variant="secondary" label="Secondary variant" value="100" min="0" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Step</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:1rem;max-width:16rem">
            <x-number-field name="step1" label="Step: 1" value="0" min="0" max="100" step="1" description="Increments by 1" />
            <x-number-field name="step5" label="Step: 5" value="0" min="0" max="100" step="5" description="Increments by 5" />
            <x-number-field name="step10" label="Step: 10" value="0" min="0" max="100" step="10" description="Increments by 10" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-number-field label="Step: 5" value="0" min="0" max="100" step="5"
    description="Increments by 5" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Description</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:1rem;max-width:16rem">
            <x-number-field name="width-desc" label="Width" value="1024" min="0" description="Enter the width in pixels" />
            <x-number-field name="qty-desc" label="Quantity" value="1" min="0" max="100" description="Value must be between 0 and 100" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-number-field label="Width" value="1024" min="0"
    description="Enter the width in pixels" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Required</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:1rem;max-width:16rem">
            <x-number-field name="quantity-req" label="Quantity" required min="0" />
            <x-number-field name="rating-req" label="Rating" required value="1" min="1" max="10" description="Rate from 1 to 10" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-number-field label="Quantity" required min="0" /&gt;
&lt;x-number-field label="Rating" required value="1" min="1" max="10"
    description="Rate from 1 to 10" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Validation</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:1rem;max-width:16rem">
            <x-number-field name="quantity-inv" label="Quantity" required invalid value="-5" min="0" />
            <x-number-field name="percent-inv" label="Percentage" invalid value="150" min="0" max="100" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-number-field label="Quantity" required invalid value="-5" min="0" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:1rem;max-width:16rem">
            <x-number-field name="width-dis" label="Width" disabled value="1024" min="0" description="Enter the width in pixels" />
            <x-number-field name="percent-dis" label="Percentage" disabled value="50" min="0" max="100" description="Value must be between 0 and 100" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-number-field label="Width" disabled value="1024" min="0"
    description="Enter the width in pixels" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Full Width</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:400px;max-width:100%">
            <x-number-field name="width-full" label="Width" full-width value="1024" min="0" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-number-field label="Width" full-width value="1024" min="0" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">On Surface</h2>
    <div class="cd-example__stage" style="display:block">
        <x-surface style="display:flex;flex-direction:column;gap:1rem;max-width:280px;border-radius:1.5rem;padding:1.5rem">
            <x-number-field name="width-surf" variant="secondary" label="Width" full-width value="1024" min="0" description="Enter the width in pixels" />
            <x-number-field name="percent-surf" variant="secondary" label="Percentage" full-width value="50" min="0" max="100" description="Value must be between 0 and 100" />
        </x-surface>
    </div>
<pre class="cd-code"><code>&lt;x-surface&gt;
    &lt;x-number-field variant="secondary" label="Width" full-width value="1024" min="0"
        description="Enter the width in pixels" /&gt;
&lt;/x-surface&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>''</code></td><td>Field name and default id</td></tr>
            <tr><td><code>value</code></td><td><code>string | number</code></td><td><code>''</code></td><td>Current numeric value</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td><code>null</code></td><td>Label rendered above the field</td></tr>
            <tr><td><code>description</code></td><td><code>string</code></td><td><code>null</code></td><td>Helper text below the field</td></tr>
            <tr><td><code>variant</code></td><td><code>primary | secondary</code></td><td><code>primary</code></td><td>Visual style variant</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Disable the field and steppers</td></tr>
            <tr><td><code>required</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Mark the field as required</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Show the invalid/error state</td></tr>
            <tr><td><code>fullWidth</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Take full width of the container</td></tr>
            <tr><td><code>min / max / step</code></td><td><code>number</code></td><td>—</td><td>Native input constraints (pass-through attributes)</td></tr>
        </tbody>
    </table>
</div>
