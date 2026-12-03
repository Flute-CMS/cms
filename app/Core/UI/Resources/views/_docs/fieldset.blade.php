<p class="cd__lead">Groups related form fields under a legend, with an optional actions row for submit/cancel controls.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Basic</h2>
    <div class="cd-example__stage" style="display:block">
        <form style="width:100%;max-width:384px">
            <x-fieldset legend="Profile Settings">
                <x-description>Update your profile information.</x-description>
                <div class="fieldset__field">
                    <x-label for="fs-name" required>Name</x-label>
                    <x-input id="fs-name" name="name" placeholder="John Doe" />
                    <x-field-error></x-field-error>
                </div>
                <div class="fieldset__field">
                    <x-label for="fs-email" required>Email</x-label>
                    <x-input id="fs-email" type="email" name="email" placeholder="john@example.com" />
                    <x-field-error></x-field-error>
                </div>
                <div class="fieldset__field">
                    <x-label for="fs-bio" required>Bio</x-label>
                    <x-textarea id="fs-bio" name="bio" placeholder="Tell us about yourself..." />
                    <x-description>Minimum 10 characters</x-description>
                    <x-field-error></x-field-error>
                </div>
                <x-slot:actions>
                    <x-button submit><x-icon path="sl.linear.diskette" /> Save changes</x-button>
                    <x-button type="secondary">Cancel</x-button>
                </x-slot:actions>
            </x-fieldset>
        </form>
    </div>
<pre class="cd-code"><code>&lt;x-fieldset legend="Profile Settings"&gt;
    &lt;x-description&gt;Update your profile information.&lt;/x-description&gt;
    &lt;div class="fieldset__field"&gt;
        &lt;x-label for="fs-name" required&gt;Name&lt;/x-label&gt;
        &lt;x-input id="fs-name" name="name" placeholder="John Doe" /&gt;
        &lt;x-field-error&gt;&lt;/x-field-error&gt;
    &lt;/div&gt;
    &lt;div class="fieldset__field"&gt;
        &lt;x-label for="fs-email" required&gt;Email&lt;/x-label&gt;
        &lt;x-input id="fs-email" type="email" name="email" placeholder="john@example.com" /&gt;
        &lt;x-field-error&gt;&lt;/x-field-error&gt;
    &lt;/div&gt;
    &lt;div class="fieldset__field"&gt;
        &lt;x-label for="fs-bio" required&gt;Bio&lt;/x-label&gt;
        &lt;x-textarea id="fs-bio" name="bio" placeholder="Tell us about yourself..." /&gt;
        &lt;x-description&gt;Minimum 10 characters&lt;/x-description&gt;
        &lt;x-field-error&gt;&lt;/x-field-error&gt;
    &lt;/div&gt;
    &lt;x-slot:actions&gt;
        &lt;x-button submit&gt;&lt;x-icon path="sl.linear.diskette" /&gt; Save changes&lt;/x-button&gt;
        &lt;x-button type="secondary"&gt;Cancel&lt;/x-button&gt;
    &lt;/x-slot:actions&gt;
&lt;/x-fieldset&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">On Surface</h2>
    <div class="cd-example__stage" style="display:block">
        <x-surface style="width:100%;min-width:0;max-width:420px">
            <form style="width:100%">
                <x-fieldset legend="Profile Settings">
                    <x-description>Update your profile information.</x-description>
                    <div class="fieldset__field">
                        <x-label for="fss-name" required>Name</x-label>
                        <x-input id="fss-name" name="name" placeholder="John Doe" />
                        <x-field-error></x-field-error>
                    </div>
                    <div class="fieldset__field">
                        <x-label for="fss-email" required>Email</x-label>
                        <x-input id="fss-email" type="email" name="email" placeholder="john@example.com" />
                        <x-field-error></x-field-error>
                    </div>
                    <div class="fieldset__field">
                        <x-label for="fss-bio" required>Bio</x-label>
                        <x-textarea id="fss-bio" name="bio" placeholder="Tell us about yourself..." />
                        <x-description>Minimum 10 characters</x-description>
                        <x-field-error></x-field-error>
                    </div>
                    <x-slot:actions>
                        <x-button submit><x-icon path="sl.linear.diskette" /> Save changes</x-button>
                        <x-button type="tertiary">Cancel</x-button>
                    </x-slot:actions>
                </x-fieldset>
            </form>
        </x-surface>
    </div>
<pre class="cd-code"><code>&lt;x-surface&gt;
    &lt;x-fieldset legend="Profile Settings"&gt;
        &lt;x-description&gt;Update your profile information.&lt;/x-description&gt;
        &lt;div class="fieldset__field"&gt;
            &lt;x-label for="name" required&gt;Name&lt;/x-label&gt;
            &lt;x-input name="name" placeholder="John Doe" /&gt;
        &lt;/div&gt;
        &lt;!-- ...more fields... --&gt;
        &lt;x-slot:actions&gt;
            &lt;x-button submit&gt;&lt;x-icon path="sl.linear.diskette" /&gt; Save changes&lt;/x-button&gt;
            &lt;x-button type="tertiary"&gt;Cancel&lt;/x-button&gt;
        &lt;/x-slot:actions&gt;
    &lt;/x-fieldset&gt;
&lt;/x-surface&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Legend via slot</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:100%;max-width:384px">
            <x-fieldset>
                <x-slot:legend>Notifications</x-slot:legend>
                <x-description>Choose how you want to be notified.</x-description>
                <div class="fieldset__field">
                    <x-label for="fsl-topic" required>Topic</x-label>
                    <x-input id="fsl-topic" name="topic" placeholder="Product updates" />
                </div>
            </x-fieldset>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-fieldset&gt;
    &lt;x-slot:legend&gt;Notifications&lt;/x-slot:legend&gt;
    &lt;x-description&gt;Choose how you want to be notified.&lt;/x-description&gt;
    &lt;div class="fieldset__field"&gt;
        &lt;x-label for="topic" required&gt;Topic&lt;/x-label&gt;
        &lt;x-input name="topic" placeholder="Product updates" /&gt;
    &lt;/div&gt;
&lt;/x-fieldset&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>legend</code></td><td><code>string</code></td><td>—</td><td>Legend text rendered above the group (also accepts a <code>&lt;x-slot:legend&gt;</code>)</td></tr>
            <tr><td><code>label</code></td><td><code>string | Htmlable</code></td><td>—</td><td>Alias for the legend when <code>legend</code> is not set</td></tr>
            <tr><td><code>class</code></td><td><code>string</code></td><td><code>''</code></td><td>Extra classes merged onto the <code>&lt;fieldset&gt;</code></td></tr>
            <tr><td><code>slot</code></td><td><code>slot</code></td><td>—</td><td>Field content, wrapped in the <code>fieldset__field_group</code> container</td></tr>
            <tr><td><code>actions</code></td><td><code>slot</code></td><td>—</td><td>Named slot for the trailing actions row (buttons)</td></tr>
        </tbody>
    </table>
</div>
