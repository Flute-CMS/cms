<p class="cd__lead">Group related checkboxes so several options can be selected at once, with a shared label, description and validation.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Basic</h2>
    <div class="cd-example__stage" style="display:block">
        <x-checkbox-group name="interests" label="Select your interests" description="Choose all that apply">
            <x-checkbox value="coding" label="Coding" description="Love building software" />
            <x-checkbox value="design" label="Design" description="Enjoy creating beautiful interfaces" />
            <x-checkbox value="writing" label="Writing" description="Passionate about content creation" />
        </x-checkbox-group>
    </div>
<pre class="cd-code"><code>&lt;x-checkbox-group name="interests" label="Select your interests" description="Choose all that apply"&gt;
    &lt;x-checkbox value="coding" label="Coding" description="Love building software" /&gt;
    &lt;x-checkbox value="design" label="Design" description="Enjoy creating beautiful interfaces" /&gt;
    &lt;x-checkbox value="writing" label="Writing" description="Passionate about content creation" /&gt;
&lt;/x-checkbox-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Controlled</h2>
    <div class="cd-example__stage" style="display:block">
        <x-checkbox-group name="skills" label="Your skills" style="min-width:320px">
            <x-checkbox value="coding" label="Coding" checked />
            <x-checkbox value="design" label="Design" checked />
            <x-checkbox value="writing" label="Writing" />
        </x-checkbox-group>
    </div>
<pre class="cd-code"><code>&lt;x-checkbox-group name="skills" label="Your skills"&gt;
    &lt;x-checkbox value="coding" label="Coding" checked /&gt;
    &lt;x-checkbox value="design" label="Design" checked /&gt;
    &lt;x-checkbox value="writing" label="Writing" /&gt;
&lt;/x-checkbox-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage" style="display:block">
        <x-checkbox-group name="disabled-features" label="Features" description="Feature selection is temporarily disabled" disabled>
            <x-checkbox value="feature1" label="Feature 1" description="This feature is coming soon" disabled />
            <x-checkbox value="feature2" label="Feature 2" description="This feature is coming soon" disabled />
        </x-checkbox-group>
    </div>
<pre class="cd-code"><code>&lt;x-checkbox-group name="disabled-features" label="Features" disabled&gt;
    &lt;x-checkbox value="feature1" label="Feature 1" description="This feature is coming soon" disabled /&gt;
    &lt;x-checkbox value="feature2" label="Feature 2" description="This feature is coming soon" disabled /&gt;
&lt;/x-checkbox-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Validation</h2>
    <div class="cd-example__stage" style="display:block">
        <form style="display:flex;flex-direction:column;gap:16px;max-width:360px">
            <x-checkbox-group name="preferences" label="Preferences" required error="Please select at least one notification method.">
                <x-checkbox value="email" label="Email notifications" />
                <x-checkbox value="sms" label="SMS notifications" />
                <x-checkbox value="push" label="Push notifications" />
            </x-checkbox-group>
            <div><x-button submit>Submit</x-button></div>
        </form>
    </div>
<pre class="cd-code"><code>&lt;x-checkbox-group name="preferences" label="Preferences" required
                  error="Please select at least one notification method."&gt;
    &lt;x-checkbox value="email" label="Email notifications" /&gt;
    &lt;x-checkbox value="sms" label="SMS notifications" /&gt;
    &lt;x-checkbox value="push" label="Push notifications" /&gt;
&lt;/x-checkbox-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">On Surface</h2>
    <div class="cd-example__stage" style="display:block">
        <x-surface style="border-radius:24px;padding:24px;width:100%">
            <x-checkbox-group name="interests-surface" variant="secondary" label="Select your interests" description="Choose all that apply">
                <x-checkbox value="coding" variant="secondary" label="Coding" description="Love building software" />
                <x-checkbox value="design" variant="secondary" label="Design" description="Enjoy creating beautiful interfaces" />
                <x-checkbox value="writing" variant="secondary" label="Writing" description="Passionate about content creation" />
            </x-checkbox-group>
        </x-surface>
    </div>
<pre class="cd-code"><code>&lt;x-surface&gt;
    &lt;x-checkbox-group name="interests" variant="secondary" label="Select your interests"&gt;
        &lt;x-checkbox value="coding" variant="secondary" label="Coding" description="Love building software" /&gt;
        &lt;x-checkbox value="design" variant="secondary" label="Design" /&gt;
        &lt;x-checkbox value="writing" variant="secondary" label="Writing" /&gt;
    &lt;/x-checkbox-group&gt;
&lt;/x-surface&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Features &amp; add-ons</h2>
    <div class="cd-example__stage" style="display:block">
        <x-checkbox-group name="notification-preferences" label="Notification preferences" description="Choose how you want to receive updates" style="min-width:320px">
            <x-checkbox value="email" variant="secondary" label="Email Notifications" description="Receive updates via email" />
            <x-checkbox value="sms" variant="secondary" label="SMS Alerts" description="Get instant SMS notifications" />
            <x-checkbox value="push" variant="secondary" label="Push Notifications" description="Browser and mobile push alerts" />
        </x-checkbox-group>
    </div>
<pre class="cd-code"><code>&lt;x-checkbox-group name="notification-preferences" label="Notification preferences"
                  description="Choose how you want to receive updates"&gt;
    &lt;x-checkbox value="email" variant="secondary" label="Email Notifications" description="Receive updates via email" /&gt;
    &lt;x-checkbox value="sms" variant="secondary" label="SMS Alerts" description="Get instant SMS notifications" /&gt;
    &lt;x-checkbox value="push" variant="secondary" label="Push Notifications" description="Browser and mobile push alerts" /&gt;
&lt;/x-checkbox-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Select all (indeterminate)</h2>
    <div class="cd-example__stage" style="display:block">
        <div>
            <x-checkbox name="select-all" label="Select all" />
            <div style="margin-left:24px;display:flex;flex-direction:column;gap:8px">
                <x-checkbox-group name="select-all-group">
                    <x-checkbox value="coding" label="Coding" checked />
                    <x-checkbox value="design" label="Design" />
                    <x-checkbox value="writing" label="Writing" />
                </x-checkbox-group>
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-checkbox name="select-all" label="Select all" /&gt;
&lt;x-checkbox-group name="options"&gt;
    &lt;x-checkbox value="coding" label="Coding" checked /&gt;
    &lt;x-checkbox value="design" label="Design" /&gt;
    &lt;x-checkbox value="writing" label="Writing" /&gt;
&lt;/x-checkbox-group&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <h3 style="margin:12px 0 4px;font-size:14px;opacity:.7">&lt;x-checkbox-group&gt;</h3>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>''</code></td><td>Field name shared by every checkbox in the group</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td>—</td><td>Group legend text</td></tr>
            <tr><td><code>description</code></td><td><code>string</code></td><td>—</td><td>Helper text under the group</td></tr>
            <tr><td><code>error</code></td><td><code>string</code></td><td>—</td><td>Validation error message</td></tr>
            <tr><td><code>required</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Mark the group as required</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Disable the whole group</td></tr>
            <tr><td><code>variant</code></td><td><code>primary | secondary</code></td><td><code>primary</code></td><td>Visual style (pass to each checkbox to recolor)</td></tr>
        </tbody>
    </table>
    <h3 style="margin:16px 0 4px;font-size:14px;opacity:.7">&lt;x-checkbox&gt;</h3>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td>—</td><td>Field name (set by the group in practice)</td></tr>
            <tr><td><code>value</code></td><td><code>string</code></td><td><code>1</code></td><td>Submitted value when checked</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td><code>''</code></td><td>Checkbox label text</td></tr>
            <tr><td><code>description</code></td><td><code>string</code></td><td>—</td><td>Helper text under the checkbox</td></tr>
            <tr><td><code>checked</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the box is checked</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Disable this checkbox</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Render the invalid skin</td></tr>
            <tr><td><code>variant</code></td><td><code>primary | secondary</code></td><td><code>primary</code></td><td>Visual style</td></tr>
        </tbody>
    </table>
</div>
