<p class="cd__lead">Primitive single-line text input that accepts standard HTML attributes.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage">
        <div style="width:256px;max-width:100%"><x-fields.input placeholder="Enter your name" aria-label="Name" /></div>
    </div>
<pre class="cd-code"><code>&lt;x-fields.input placeholder="Enter your name" aria-label="Name" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Input Types</h2>
    <div class="cd-example__stage">
        <div style="width:320px;max-width:100%;display:flex;flex-direction:column;gap:16px">
            <div style="display:flex;flex-direction:column;gap:4px">
                <x-label for="input-type-email">Email</x-label>
                <x-fields.input id="input-type-email" type="email" placeholder="jane@example.com" />
            </div>
            <div style="display:flex;flex-direction:column;gap:4px">
                <x-label for="input-type-number">Age</x-label>
                <x-fields.input id="input-type-number" type="number" min="0" placeholder="30" />
            </div>
            <div style="display:flex;flex-direction:column;gap:4px">
                <x-label for="input-type-password">Password</x-label>
                <x-fields.input id="input-type-password" type="password" placeholder="••••••••" />
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-label for="email"&gt;Email&lt;/x-label&gt;
&lt;x-fields.input id="email" type="email" placeholder="jane@example.com" /&gt;

&lt;x-label for="age"&gt;Age&lt;/x-label&gt;
&lt;x-fields.input id="age" type="number" min="0" placeholder="30" /&gt;

&lt;x-label for="pw"&gt;Password&lt;/x-label&gt;
&lt;x-fields.input id="pw" type="password" placeholder="••••••••" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Controlled</h2>
    <div class="cd-example__stage">
        <div style="width:320px;max-width:100%;display:flex;flex-direction:column;gap:8px">
            <x-fields.input value="acme.com" aria-label="Domain" placeholder="domain" />
            <span style="padding:0 4px;font-size:14px;opacity:.7">https://acme.com</span>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-fields.input value="acme.com" aria-label="Domain" placeholder="domain" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Full Width</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:400px;max-width:100%">
            <x-fields.input placeholder="Full width input" class="input-group__input" style="width:100%" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-fields.input placeholder="Full width input" style="width:100%" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Prefix &amp; Suffix</h2>
    <div class="cd-example__stage">
        <div style="width:320px;max-width:100%;display:flex;flex-direction:column;gap:12px">
            <x-fields.input prefix="@" placeholder="username" aria-label="Username" />
            <x-fields.input postPrefix=".com" placeholder="my-site" aria-label="Domain" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-fields.input prefix="@" placeholder="username" /&gt;
&lt;x-fields.input postPrefix=".com" placeholder="my-site" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Description</h2>
    <div class="cd-example__stage">
        <div style="width:320px;max-width:100%">
            <x-fields.input placeholder="you@example.com" description="We'll never share your email." aria-label="Email" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-fields.input placeholder="you@example.com"
    description="We'll never share your email." /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Search &amp; Number</h2>
    <div class="cd-example__stage">
        <div style="width:320px;max-width:100%;display:flex;flex-direction:column;gap:12px">
            <x-fields.input type="search" placeholder="Search..." aria-label="Search" />
            <x-fields.input type="number" value="4" min="0" max="10" aria-label="Quantity" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-fields.input type="search" placeholder="Search..." /&gt;
&lt;x-fields.input type="number" value="4" min="0" max="10" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">In Surface</h2>
    <div class="cd-example__stage">
        <x-surface variant="secondary" style="width:280px;max-width:100%;padding:16px;border-radius:20px;display:flex;align-items:center">
            <x-fields.input placeholder="Your name" style="width:100%" aria-label="Name" />
        </x-surface>
    </div>
<pre class="cd-code"><code>&lt;x-surface variant="secondary"&gt;
    &lt;x-fields.input placeholder="Your name" /&gt;
&lt;/x-surface&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled &amp; Read Only</h2>
    <div class="cd-example__stage">
        <div style="width:320px;max-width:100%;display:flex;flex-direction:column;gap:12px">
            <x-fields.input placeholder="Disabled" disabled />
            <x-fields.input value="Read only value" readOnly />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-fields.input placeholder="Disabled" disabled /&gt;
&lt;x-fields.input value="Read only value" readOnly /&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>type</code></td><td><code>text | email | password | number | search | date | time | color | range | file</code></td><td><code>text</code></td><td>Native input type; some types swap in a richer control</td></tr>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>''</code></td><td>Name for form submission</td></tr>
            <tr><td><code>value</code></td><td><code>string</code></td><td><code>''</code></td><td>Initial value</td></tr>
            <tr><td><code>prefix</code></td><td><code>string</code></td><td><code>''</code></td><td>Leading adornment inside the field</td></tr>
            <tr><td><code>postPrefix</code></td><td><code>string</code></td><td><code>false</code></td><td>Trailing adornment inside the field</td></tr>
            <tr><td><code>description</code></td><td><code>string</code></td><td><code>null</code></td><td>Helper text below the field (alias: <code>help</code>)</td></tr>
            <tr><td><code>readOnly</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Makes the input read-only</td></tr>
            <tr><td><code>toggle</code></td><td><code>boolean</code></td><td><code>true</code></td><td>Show the visibility toggle for <code>password</code></td></tr>
            <tr><td><code>filePond</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Use the FilePond uploader for <code>file</code> type</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Disables the input (native attribute)</td></tr>
            <tr><td><code>placeholder</code></td><td><code>string</code></td><td>—</td><td>Placeholder text (passed through)</td></tr>
        </tbody>
    </table>
</div>
