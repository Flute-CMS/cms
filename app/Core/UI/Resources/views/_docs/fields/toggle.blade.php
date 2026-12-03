<p class="cd__lead">A switch toggles a single setting on or off, mirroring a checked/unchecked state.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage"><x-fields.toggle name="notifications" label="Enable notifications" /></div>
<pre class="cd-code"><code>&lt;x-fields.toggle name="notifications" label="Enable notifications" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Default Selected</h2>
    <div class="cd-example__stage"><x-fields.toggle name="notifications-on" label="Enable notifications" checked /></div>
<pre class="cd-code"><code>&lt;x-fields.toggle name="notifications-on" label="Enable notifications" checked /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Sizes</h2>
    <div class="cd-example__stage" style="gap:24px">
        <x-fields.toggle name="size-sm" size="sm" label="Small" checked />
        <x-fields.toggle name="size-md" size="md" label="Medium" checked />
        <x-fields.toggle name="size-lg" size="lg" label="Large" checked />
    </div>
<pre class="cd-code"><code>&lt;x-fields.toggle size="sm" label="Small" /&gt;
&lt;x-fields.toggle size="md" label="Medium" /&gt;
&lt;x-fields.toggle size="lg" label="Large" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Description</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:24rem">
            <x-fields.toggle name="public-profile" label="Public profile" description="Allow others to see your profile information" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-fields.toggle name="public-profile"
    label="Public profile"
    description="Allow others to see your profile information" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage">
        <x-fields.toggle name="disabled-off" label="Enable notifications" disabled />
        <x-fields.toggle name="disabled-on" label="Enable notifications" checked disabled />
    </div>
<pre class="cd-code"><code>&lt;x-fields.toggle name="disabled-off" label="Enable notifications" disabled /&gt;
&lt;x-fields.toggle name="disabled-on" label="Enable notifications" checked disabled /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Without Label</h2>
    <div class="cd-example__stage"><x-fields.toggle name="bare" aria-label="Enable notifications" /></div>
<pre class="cd-code"><code>&lt;x-fields.toggle name="bare" aria-label="Enable notifications" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Icons</h2>
    <div class="cd-example__stage" style="gap:12px">
        <x-fields.toggle name="icon-check" size="lg" aria-label="Confirm" checked>
            <x-slot:thumb><x-icon path="sl.linear.unread" /></x-slot:thumb>
        </x-fields.toggle>
        <x-fields.toggle name="icon-theme" size="lg" aria-label="Theme" checked>
            <x-slot:thumb><x-icon path="sl.linear.sun" /></x-slot:thumb>
        </x-fields.toggle>
        <x-fields.toggle name="icon-bell" size="lg" aria-label="Notification" checked>
            <x-slot:thumb><x-icon path="sl.linear.bell" /></x-slot:thumb>
        </x-fields.toggle>
        <x-fields.toggle name="icon-mic" size="lg" aria-label="Microphone" checked>
            <x-slot:thumb><x-icon path="sl.linear.microphone" /></x-slot:thumb>
        </x-fields.toggle>
    </div>
<pre class="cd-code"><code>&lt;x-fields.toggle name="icon-check" size="lg" aria-label="Confirm" checked&gt;
    &lt;x-slot:thumb&gt;&lt;x-icon path="sl.linear.unread" /&gt;&lt;/x-slot:thumb&gt;
&lt;/x-fields.toggle&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Group</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:16px;max-width:24rem">
            <x-fields.toggle name="grp-notifications" label="Allow Notifications" />
            <x-fields.toggle name="grp-marketing" label="Marketing emails" />
            <x-fields.toggle name="grp-social" label="Social media updates" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;div style="display:flex;flex-direction:column;gap:16px"&gt;
    &lt;x-fields.toggle name="grp-notifications" label="Allow Notifications" /&gt;
    &lt;x-fields.toggle name="grp-marketing" label="Marketing emails" /&gt;
    &lt;x-fields.toggle name="grp-social" label="Social media updates" /&gt;
&lt;/div&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">In a Form</h2>
    <div class="cd-example__stage" style="display:block">
        <form style="display:flex;flex-direction:column;gap:16px;max-width:24rem" data-no-submit>
            <x-fields.toggle name="f-notifications" label="Enable notifications" />
            <x-fields.toggle name="f-newsletter" label="Subscribe to newsletter" checked />
            <x-fields.toggle name="f-marketing" label="Receive marketing updates" />
            <x-button size="sm" submit>Submit</x-button>
        </form>
    </div>
<pre class="cd-code"><code>&lt;form&gt;
    &lt;x-fields.toggle name="f-notifications" label="Enable notifications" /&gt;
    &lt;x-fields.toggle name="f-newsletter" label="Subscribe to newsletter" checked /&gt;
    &lt;x-fields.toggle name="f-marketing" label="Receive marketing updates" /&gt;
    &lt;x-button size="sm" submit&gt;Submit&lt;/x-button&gt;
&lt;/form&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Invalid</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:24rem">
            <x-fields.toggle name="terms" label="Accept terms" error="You must accept the terms to continue" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-fields.toggle name="terms" label="Accept terms"
    error="You must accept the terms to continue" /&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>''</code></td><td>Form field name of the checkbox input</td></tr>
            <tr><td><code>id</code></td><td><code>string</code></td><td><code>$name</code></td><td>Explicit id for the input element</td></tr>
            <tr><td><code>checked</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the switch starts in the on state</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td>—</td><td>Visible label rendered after the control</td></tr>
            <tr><td><code>description</code></td><td><code>string</code></td><td>—</td><td>Helper text shown below the switch</td></tr>
            <tr><td><code>error</code></td><td><code>string</code></td><td>—</td><td>Error message; also forces the invalid state</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Mark the field as invalid</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the switch is disabled</td></tr>
            <tr><td><code>value</code></td><td><code>string</code></td><td><code>'1'</code></td><td>Submitted value when checked</td></tr>
            <tr><td><code>size</code></td><td><code>sm | md | lg</code></td><td>—</td><td>Size of the switch</td></tr>
            <tr><td><code>thumb</code> (slot)</td><td><code>slot</code></td><td>—</td><td>Content rendered inside the thumb (e.g. an icon)</td></tr>
        </tbody>
    </table>
</div>
