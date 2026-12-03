<p class="cd__lead">An accessible label associated with form controls. Communicates required, disabled and invalid states to screen readers.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:4px;max-width:16rem">
            <x-forms.label for="name">Name</x-forms.label>
            <x-fields.input name="name" placeholder="Enter your name" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-forms.label for="name"&gt;Name&lt;/x-forms.label&gt;
&lt;x-fields.input name="name" placeholder="Enter your name" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Required Indicator</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:4px;max-width:16rem">
            <x-forms.label for="email" required>Email Address</x-forms.label>
            <x-fields.input name="email" type="email" placeholder="you@example.com" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-forms.label for="email" required&gt;Email Address&lt;/x-forms.label&gt;
&lt;x-fields.input name="email" type="email" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Disabled State</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:4px;max-width:16rem">
            <x-forms.label for="username" disabled>Username</x-forms.label>
            <x-fields.input name="username" placeholder="Username" disabled />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-forms.label for="username" disabled&gt;Username&lt;/x-forms.label&gt;
&lt;x-fields.input name="username" disabled /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Invalid State</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:4px;max-width:16rem">
            <x-forms.label for="password" invalid>Password</x-forms.label>
            <x-fields.input name="password" type="password" aria-invalid="true" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-forms.label for="password" invalid&gt;Password&lt;/x-forms.label&gt;
&lt;x-fields.input name="password" type="password" /&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>for</code></td><td><code>string</code></td><td>—</td><td>The id of the element the label is associated with</td></tr>
            <tr><td><code>required</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Display a required indicator (asterisk)</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the label is in a disabled state</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the label is in an invalid state (danger color)</td></tr>
        </tbody>
    </table>
</div>
