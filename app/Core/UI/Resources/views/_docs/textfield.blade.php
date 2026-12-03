<p class="cd__lead">A text input for a single line of free-form text, with label, description and validation states.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:256px;max-width:100%">
            <x-textfield name="email" type="email" label="Email" placeholder="Enter your email" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-textfield name="email" type="email" label="Email" placeholder="Enter your email" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Input Types</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:256px;max-width:100%;display:flex;flex-direction:column;gap:16px">
            <x-textfield name="password" type="password" label="Password" placeholder="••••••••" />
            <x-textfield name="age" type="number" min="0" max="150" label="Age" placeholder="21" />
            <x-textfield name="email2" type="email" label="Email" placeholder="user@example.com" />
            <x-textfield name="website" type="url" label="Website" placeholder="https://example.com" />
            <x-textfield name="phone" type="tel" label="Phone" placeholder="+1 (555) 000-0000" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-textfield name="password" type="password" label="Password" placeholder="••••••••" /&gt;
&lt;x-textfield name="age" type="number" min="0" max="150" label="Age" placeholder="21" /&gt;
&lt;x-textfield name="email" type="email" label="Email" placeholder="user@example.com" /&gt;
&lt;x-textfield name="website" type="url" label="Website" placeholder="https://example.com" /&gt;
&lt;x-textfield name="phone" type="tel" label="Phone" placeholder="+1 (555) 000-0000" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Description</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:256px;max-width:100%">
            <x-textfield name="username" label="Username" placeholder="Enter username"
                description="Choose a unique username for your account" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-textfield name="username" label="Username" placeholder="Enter username"
    description="Choose a unique username for your account" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Required</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:256px;max-width:100%">
            <x-textfield name="fullName" required label="Full Name" placeholder="John Doe"
                description="This field is required" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-textfield name="fullName" required label="Full Name" placeholder="John Doe"
    description="This field is required" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:256px;max-width:100%">
            <x-textfield name="accountId" disabled value="USR-12345" label="Account ID"
                placeholder="Auto-generated" description="This field cannot be edited" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-textfield name="accountId" disabled value="USR-12345" label="Account ID"
    placeholder="Auto-generated" description="This field cannot be edited" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Error</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:256px;max-width:100%">
            <x-textfield name="email3" type="email" invalid label="Email" placeholder="user@example.com" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-textfield name="email" type="email" invalid label="Email" placeholder="user@example.com" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Validation</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:256px;max-width:100%;display:flex;flex-direction:column;gap:16px">
            <x-textfield name="username2" required invalid value="jd" label="Username" placeholder="jane_doe"
                description="Username must be at least 3 characters." />
            <x-textfield name="displayName" required value="Jane Doe" label="Display name" placeholder="Jane"
                description="Looks good." />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-textfield name="username" required invalid value="jd" label="Username"
    description="Username must be at least 3 characters." /&gt;
&lt;x-textfield name="displayName" required value="Jane Doe" label="Display name"
    description="Looks good." /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Full Width</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:400px;max-width:100%;display:flex;flex-direction:column;gap:16px">
            <x-textfield full-width name="name" label="Your name" placeholder="John" />
            <x-textfield full-width invalid required name="password2" type="password" label="Password"
                description="Password must be longer than 8 characters" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-textfield full-width name="name" label="Your name" placeholder="John" /&gt;
&lt;x-textfield full-width invalid required name="password" type="password" label="Password" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">On Surface</h2>
    <div class="cd-example__stage" style="display:block">
        <x-surface class="p-6" style="min-width:340px;border-radius:24px;padding:24px;display:flex;flex-direction:column;gap:16px">
            <x-textfield full-width variant="secondary" name="sname" label="Your name" placeholder="John"
                description="We'll never share this with anyone else" />
            <x-textfield full-width variant="secondary" name="semail" type="email" label="Email"
                placeholder="john@example.com" />
        </x-surface>
    </div>
<pre class="cd-code"><code>&lt;x-surface&gt;
    &lt;x-textfield variant="secondary" name="name" label="Your name" placeholder="John"
        description="We'll never share this with anyone else" /&gt;
    &lt;x-textfield variant="secondary" name="email" type="email" label="Email"
        placeholder="john@example.com" /&gt;
&lt;/x-surface&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Affixes</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:256px;max-width:100%;display:flex;flex-direction:column;gap:16px">
            <x-textfield name="price" type="number" label="Price" placeholder="0.00" prefix="$" />
            <x-textfield name="handle" label="Handle" placeholder="username" suffix="@example.com" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-textfield name="price" type="number" label="Price" placeholder="0.00" prefix="$" /&gt;
&lt;x-textfield name="handle" label="Handle" placeholder="username" suffix="@example.com" /&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>''</code></td><td>Field name and default id</td></tr>
            <tr><td><code>value</code></td><td><code>string</code></td><td><code>''</code></td><td>Initial input value</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td>—</td><td>Label rendered above the input</td></tr>
            <tr><td><code>description</code></td><td><code>string</code></td><td>—</td><td>Helper text shown below the input</td></tr>
            <tr><td><code>type</code></td><td><code>text | email | password | number | url | tel …</code></td><td><code>text</code></td><td>Native input type</td></tr>
            <tr><td><code>variant</code></td><td><code>primary | secondary</code></td><td><code>primary</code></td><td>Visual style (secondary suits surfaces)</td></tr>
            <tr><td><code>fullWidth</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Stretch to the container width</td></tr>
            <tr><td><code>prefix</code></td><td><code>string</code></td><td>—</td><td>Affix rendered before the input</td></tr>
            <tr><td><code>suffix</code></td><td><code>string</code></td><td>—</td><td>Affix rendered after the input</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Disable the input</td></tr>
            <tr><td><code>required</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Mark the field as required</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Render the error/invalid state</td></tr>
        </tbody>
    </table>
</div>
