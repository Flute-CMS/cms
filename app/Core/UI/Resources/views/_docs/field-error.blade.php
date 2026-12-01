<p class="cd__lead">Displays validation error messages for form fields. The error is hidden by default and only appears (with a smooth opacity transition) when the field is marked invalid via the <code>data-visible</code> attribute.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Basic Validation</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:16rem;max-width:100%;display:flex;flex-direction:column;gap:6px">
            <x-label for="fe-username">Username</x-label>
            <x-input id="fe-username" placeholder="Enter username" value="jr" />
            <x-field-error data-visible="true">Username must be at least 3 characters</x-field-error>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-label for="username"&gt;Username&lt;/x-label&gt;
&lt;x-input id="username" placeholder="Enter username" value="jr" /&gt;
&lt;x-field-error data-visible="true"&gt;Username must be at least 3 characters&lt;/x-field-error&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Custom Validation Logic</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:16rem;max-width:100%;display:flex;flex-direction:column;gap:6px">
            <x-label for="fe-email" invalid>Email</x-label>
            <x-input id="fe-email" type="email" value="hello.example.com" />
            <x-field-error data-visible="true">Email must include @ symbol</x-field-error>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-label for="email" invalid&gt;Email&lt;/x-label&gt;
&lt;x-input id="email" type="email" value="hello.example.com" /&gt;
&lt;x-field-error data-visible="true"&gt;Email must include @ symbol&lt;/x-field-error&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Multiple Error Messages</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:18rem;max-width:100%;display:flex;flex-direction:column;gap:6px">
            <x-label for="fe-password" invalid>Password</x-label>
            <x-input id="fe-password" type="password" value="12" />
            <x-field-error data-visible="true">
                <div>Must be at least 8 characters</div>
                <div>Must contain an uppercase letter</div>
                <div>Must contain a number</div>
            </x-field-error>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-field-error data-visible="true"&gt;
    &lt;div&gt;Must be at least 8 characters&lt;/div&gt;
    &lt;div&gt;Must contain an uppercase letter&lt;/div&gt;
    &lt;div&gt;Must contain a number&lt;/div&gt;
&lt;/x-field-error&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Bound To A Field</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:16rem;max-width:100%;display:flex;flex-direction:column;gap:6px">
            <x-label for="fe-handle">Handle</x-label>
            <x-input id="fe-handle" placeholder="@handle" value="@" />
            <x-field-error field="handle" data-visible="true">This handle is already taken</x-field-error>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-field-error field="handle" data-visible="true"&gt;This handle is already taken&lt;/x-field-error&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Hidden (Valid) State</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:16rem;max-width:100%;display:flex;flex-direction:column;gap:6px">
            <x-label for="fe-valid">Username</x-label>
            <x-input id="fe-valid" value="jordan" />
            <x-field-error>Username must be at least 3 characters</x-field-error>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-field-error&gt;Username must be at least 3 characters&lt;/x-field-error&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>field</code></td><td><code>string</code></td><td>—</td><td>Name of the field this error is bound to (emits <code>data-field-error</code>)</td></tr>
            <tr><td><code>class</code></td><td><code>string</code></td><td><code>''</code></td><td>Additional CSS classes</td></tr>
            <tr><td><code>data-visible</code></td><td><code>attribute</code></td><td>—</td><td>Reveals the message; without it the error stays collapsed (opacity 0, height 0)</td></tr>
        </tbody>
    </table>
</div>
