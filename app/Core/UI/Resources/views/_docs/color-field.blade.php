<p class="cd__lead">Color input field with labels, descriptions, and validation.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Basic</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:280px;max-width:100%">
            <x-color-field name="color" label="Color" value="#0485F7" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-color-field name="color" label="Color" value="#0485F7" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Description</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:280px;max-width:100%;display:flex;flex-direction:column;gap:16px">
            <x-color-field name="color" label="Primary Color" value="#3B82F6"
                description="Enter your brand's primary color" />
            <x-color-field name="accent-color" label="Accent Color" value="#F59E0B"
                description="Used for highlights and CTAs" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-color-field name="color" label="Primary Color" value="#3B82F6"
    description="Enter your brand's primary color" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Required</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:280px;max-width:100%;display:flex;flex-direction:column;gap:16px">
            <x-color-field name="brand" label="Brand Color" required />
            <x-color-field name="theme" label="Theme Color" required
                description="Required field" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-color-field name="brand" label="Brand Color" required /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:280px;max-width:100%;display:flex;flex-direction:column;gap:16px">
            <x-color-field name="color" label="Color" value="#0485F7" disabled
                description="This color field is disabled" />
            <x-color-field name="color-empty" label="Color" disabled
                description="This color field is disabled" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-color-field name="color" label="Color" value="#0485F7" disabled
    description="This color field is disabled" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Read Only</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:280px;max-width:100%">
            <x-color-field name="color" label="Color" value="#8B5CF6" readOnly
                description="This value cannot be edited" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-color-field name="color" label="Color" value="#8B5CF6" readOnly /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Invalid</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:280px;max-width:100%;display:flex;flex-direction:column;gap:16px">
            <x-color-field name="color" label="Color" required invalid
                error="Please enter a valid hex color" />
            <x-color-field name="invalid-color" label="Background Color" invalid
                error="Invalid color format. Use hex (e.g., #FF5733)" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-color-field name="color" label="Color" invalid
    error="Please enter a valid hex color" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Full Width</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:400px;max-width:100%;display:flex;flex-direction:column;gap:16px">
            <x-color-field name="color" label="Brand Color" value="#10B981" style="width:100%" />
            <x-color-field name="color-theme" label="Theme Color" value="#8B5CF6" style="width:100%" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-color-field name="color" label="Brand Color" value="#10B981" style="width:100%" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">On Surface</h2>
    <div class="cd-example__stage" style="display:block">
        <x-surface style="width:320px;max-width:100%;padding:16px">
            <x-color-field name="color" label="Theme Color" value="#3B82F6"
                description="Select your theme color" />
        </x-surface>
    </div>
<pre class="cd-code"><code>&lt;x-surface&gt;
    &lt;x-color-field name="color" label="Theme Color" value="#3B82F6"
        description="Select your theme color" /&gt;
&lt;/x-surface&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">In a Form</h2>
    <div class="cd-example__stage" style="display:block">
        <form style="width:280px;max-width:100%;display:flex;flex-direction:column;gap:16px">
            <x-color-field name="brand-color" label="Brand Color" required value="#0485F7"
                description="Choose your brand's primary color" />
            <x-button submit block>Save Color</x-button>
        </form>
    </div>
<pre class="cd-code"><code>&lt;form&gt;
    &lt;x-color-field name="brand-color" label="Brand Color" required
        description="Choose your brand's primary color" /&gt;
    &lt;x-button submit block&gt;Save Color&lt;/x-button&gt;
&lt;/form&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>''</code></td><td>Form field name</td></tr>
            <tr><td><code>value</code></td><td><code>string</code></td><td><code>#000000</code></td><td>Hex color value (3 or 6 digits)</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td>—</td><td>Field label</td></tr>
            <tr><td><code>description</code></td><td><code>string</code></td><td>—</td><td>Helper text below the field</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Mark the field as invalid</td></tr>
            <tr><td><code>error</code></td><td><code>string</code></td><td>—</td><td>Error message (implies invalid)</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Disable the field</td></tr>
            <tr><td><code>readOnly</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Value shown but not editable</td></tr>
            <tr><td><code>required</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Mark the field as required</td></tr>
            <tr><td><code>nativeAttributes</code></td><td><code>string</code></td><td>—</td><td>Extra attributes for the native input</td></tr>
        </tbody>
    </table>
</div>
