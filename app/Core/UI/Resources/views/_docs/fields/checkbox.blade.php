<p class="cd__lead">A checkbox lets the user toggle a single option on or off, with optional label, description and validation states.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage">
        <x-fields.checkbox name="basic-terms" label="Accept terms and conditions" />
    </div>
<pre class="cd-code"><code>&lt;x-fields.checkbox name="basic-terms" label="Accept terms and conditions" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Default Selected</h2>
    <div class="cd-example__stage">
        <x-fields.checkbox name="default-notifications" label="Enable email notifications" :checked="true" />
    </div>
<pre class="cd-code"><code>&lt;x-fields.checkbox name="default-notifications" label="Enable email notifications" :checked="true" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Description</h2>
    <div class="cd-example__stage">
        <x-fields.checkbox
            name="description-notifications"
            label="Email notifications"
            description="Get notified when someone mentions you in a comment" />
    </div>
<pre class="cd-code"><code>&lt;x-fields.checkbox
    name="description-notifications"
    label="Email notifications"
    description="Get notified when someone mentions you in a comment" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Variants</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:16px">
            <x-fields.checkbox
                name="cb-primary"
                variant="primary"
                label="Primary checkbox"
                description="Standard styling with default background"
                :checked="true" />
            <x-fields.checkbox
                name="cb-secondary"
                variant="secondary"
                label="Secondary checkbox"
                description="Lower emphasis variant for use in surfaces"
                :checked="true" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-fields.checkbox variant="primary" name="cb-primary" label="Primary checkbox"
    description="Standard styling with default background" :checked="true" /&gt;
&lt;x-fields.checkbox variant="secondary" name="cb-secondary" label="Secondary checkbox"
    description="Lower emphasis variant for use in surfaces" :checked="true" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage">
        <x-fields.checkbox
            name="feature"
            label="Premium Feature"
            description="This feature is coming soon"
            :disabled="true" />
    </div>
<pre class="cd-code"><code>&lt;x-fields.checkbox name="feature" label="Premium Feature"
    description="This feature is coming soon" :disabled="true" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Invalid</h2>
    <div class="cd-example__stage">
        <x-fields.checkbox name="agreement" label="I agree to the terms" :invalid="true" />
    </div>
<pre class="cd-code"><code>&lt;x-fields.checkbox name="agreement" label="I agree to the terms" :invalid="true" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">External Label</h2>
    <div class="cd-example__stage" style="align-items:center;gap:12px">
        <x-fields.checkbox name="label-marketing" id="label-marketing" />
        <label for="label-marketing" class="label" data-slot="label">Send me marketing emails</label>
    </div>
<pre class="cd-code"><code>&lt;x-fields.checkbox name="label-marketing" id="label-marketing" /&gt;
&lt;label for="label-marketing" class="label"&gt;Send me marketing emails&lt;/label&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Form</h2>
    <div class="cd-example__stage" style="display:block">
        <form style="display:flex;flex-direction:column;gap:16px;max-width:360px">
            <div style="display:flex;flex-direction:column;gap:12px">
                <x-fields.checkbox name="notifications" value="on" label="Enable notifications" />
                <x-fields.checkbox name="newsletter" value="on" label="Subscribe to newsletter" :checked="true" />
                <x-fields.checkbox name="marketing" value="on" label="Receive marketing updates" />
            </div>
            <div><x-button size="sm" submit>Submit</x-button></div>
        </form>
    </div>
<pre class="cd-code"><code>&lt;form&gt;
    &lt;x-fields.checkbox name="notifications" value="on" label="Enable notifications" /&gt;
    &lt;x-fields.checkbox name="newsletter" value="on" label="Subscribe to newsletter" :checked="true" /&gt;
    &lt;x-fields.checkbox name="marketing" value="on" label="Receive marketing updates" /&gt;
    &lt;x-button size="sm" submit&gt;Submit&lt;/x-button&gt;
&lt;/form&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td>—</td><td>Form field name (also the input id fallback)</td></tr>
            <tr><td><code>value</code></td><td><code>string</code></td><td><code>1</code></td><td>Value submitted when checked</td></tr>
            <tr><td><code>checked</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the box is selected</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td><code>''</code></td><td>Inline label text next to the control</td></tr>
            <tr><td><code>description</code></td><td><code>string</code></td><td>—</td><td>Helper text shown below the label</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Disable the control</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Mark the field as invalid (aria-invalid on input)</td></tr>
            <tr><td><code>variant</code></td><td><code>primary | secondary</code></td><td><code>primary</code></td><td>Visual emphasis of the control</td></tr>
        </tbody>
    </table>
</div>
