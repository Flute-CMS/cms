<p class="cd__lead">A wrapper that groups related form controls — a label, control, description and error — under an optional legend.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage" style="display:block">
        <x-forms.field style="width:24rem;max-width:100%">
            <x-label for="usage-email">Email</x-label>
            <x-fields.input type="email" name="email" id="usage-email" placeholder="john@example.com" />
            <x-description>We'll never share your email.</x-description>
        </x-forms.field>
    </div>
<pre class="cd-code"><code>&lt;x-forms.field&gt;
    &lt;x-label for="email"&gt;Email&lt;/x-label&gt;
    &lt;x-fields.input type="email" name="email" id="email" placeholder="john@example.com" /&gt;
    &lt;x-description&gt;We'll never share your email.&lt;/x-description&gt;
&lt;/x-forms.field&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Legend</h2>
    <div class="cd-example__stage" style="display:block">
        <x-forms.field label="Account details" style="width:24rem;max-width:100%">
            <x-label for="legend-name">Full name</x-label>
            <x-fields.input name="name" id="legend-name" placeholder="Alex Smith" />
        </x-forms.field>
    </div>
<pre class="cd-code"><code>&lt;x-forms.field label="Account details"&gt;
    &lt;x-label for="name"&gt;Full name&lt;/x-label&gt;
    &lt;x-fields.input name="name" id="name" placeholder="Alex Smith" /&gt;
&lt;/x-forms.field&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Error</h2>
    <div class="cd-example__stage" style="display:block">
        <x-forms.field style="width:24rem;max-width:100%">
            <x-label for="err-email" :invalid="true" required>Email</x-label>
            <x-fields.input type="email" name="email" id="err-email" value="not-an-email" />
            <x-field-error field="email">Please enter a valid email address</x-field-error>
        </x-forms.field>
    </div>
<pre class="cd-code"><code>&lt;x-forms.field&gt;
    &lt;x-label for="email" :invalid="true" required&gt;Email&lt;/x-label&gt;
    &lt;x-fields.input type="email" name="email" id="email" value="not-an-email" /&gt;
    &lt;x-field-error field="email"&gt;Please enter a valid email address&lt;/x-field-error&gt;
&lt;/x-forms.field&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Basic Form</h2>
    <div class="cd-example__stage" style="display:block">
        <form class="flex flex-col gap-4" style="width:24rem;max-width:100%;display:flex;flex-direction:column;gap:1rem">
            <x-forms.field>
                <x-label for="form-email" required>Email</x-label>
                <x-fields.input type="email" name="email" id="form-email" placeholder="john@example.com" required />
                <x-field-error field="email"></x-field-error>
            </x-forms.field>

            <x-forms.field>
                <x-label for="form-password" required>Password</x-label>
                <x-fields.input type="password" name="password" id="form-password" placeholder="Enter your password" required />
                <x-description>Must be at least 8 characters with 1 uppercase and 1 number.</x-description>
                <x-field-error field="password"></x-field-error>
            </x-forms.field>

            <div style="display:flex;gap:.5rem">
                <x-button submit><x-icon path="sl.linear.unread" /> Submit</x-button>
                <x-button type="secondary">Reset</x-button>
            </div>
        </form>
    </div>
<pre class="cd-code"><code>&lt;form&gt;
    &lt;x-forms.field&gt;
        &lt;x-label for="email" required&gt;Email&lt;/x-label&gt;
        &lt;x-fields.input type="email" name="email" id="email" placeholder="john@example.com" required /&gt;
        &lt;x-field-error field="email" /&gt;
    &lt;/x-forms.field&gt;

    &lt;x-forms.field&gt;
        &lt;x-label for="password" required&gt;Password&lt;/x-label&gt;
        &lt;x-fields.input type="password" name="password" id="password" placeholder="Enter your password" required /&gt;
        &lt;x-description&gt;Must be at least 8 characters with 1 uppercase and 1 number.&lt;/x-description&gt;
        &lt;x-field-error field="password" /&gt;
    &lt;/x-forms.field&gt;

    &lt;div style="display:flex;gap:.5rem"&gt;
        &lt;x-button submit&gt;&lt;x-icon path="sl.linear.unread" /&gt; Submit&lt;/x-button&gt;
        &lt;x-button type="secondary"&gt;Reset&lt;/x-button&gt;
    &lt;/div&gt;
&lt;/form&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Custom Attributes</h2>
    <div class="cd-example__stage" style="display:block">
        <x-forms.field data-custom="foo" style="width:24rem;max-width:100%">
            <x-label for="custom-name">Display name</x-label>
            <x-fields.input name="displayName" id="custom-name" placeholder="Enter a display name" />
        </x-forms.field>
    </div>
<pre class="cd-code"><code>&lt;x-forms.field data-custom="foo"&gt;
    &lt;x-label for="name"&gt;Display name&lt;/x-label&gt;
    &lt;x-fields.input name="displayName" id="name" placeholder="Enter a display name" /&gt;
&lt;/x-forms.field&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>label</code></td><td><code>string</code></td><td>—</td><td>Optional legend rendered above the grouped controls</td></tr>
            <tr><td><code>id</code></td><td><code>string</code></td><td>—</td><td>Id applied to the fieldset element</td></tr>
            <tr><td><code>class</code></td><td><code>string</code></td><td><code>''</code></td><td>Extra classes appended to the fieldset</td></tr>
            <tr><td><code>slot</code></td><td><code>Blade</code></td><td>—</td><td>The grouped controls (label, input, description, error)</td></tr>
        </tbody>
    </table>
    <p style="margin-top:.75rem;opacity:.7;font-size:.9em">Any additional attributes (e.g. <code>data-*</code>) are forwarded to the underlying <code>&lt;fieldset&gt;</code>.</p>
</div>
