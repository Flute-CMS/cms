<p class="cd__lead">Provides supplementary text for form fields and other components.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:4px">
            <x-label for="email">Email</x-label>
            <x-input id="email" type="email" placeholder="you@example.com" aria-describedby="email-description" style="width:16rem;max-width:100%" />
            <x-description id="email-description">We'll never share your email with anyone else.</x-description>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-label for="email"&gt;Email&lt;/x-label&gt;
&lt;x-input id="email" type="email" placeholder="you@example.com" aria-describedby="email-description" /&gt;
&lt;x-description id="email-description"&gt;We'll never share your email with anyone else.&lt;/x-description&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Form Fields</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:4px">
            <x-label for="password">Password</x-label>
            <x-input id="password" type="password" aria-describedby="password-description" style="width:16rem;max-width:100%" />
            <x-description id="password-description">Must be at least 8 characters with one uppercase letter</x-description>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-label for="password"&gt;Password&lt;/x-label&gt;
&lt;x-input id="password" type="password" aria-describedby="password-description" /&gt;
&lt;x-description id="password-description"&gt;Must be at least 8 characters with one uppercase letter&lt;/x-description&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Standalone</h2>
    <div class="cd-example__stage">
        <x-description>This is a standalone description with muted text color.</x-description>
    </div>
<pre class="cd-code"><code>&lt;x-description&gt;This is a standalone description with muted text color.&lt;/x-description&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>class</code></td><td><code>string</code></td><td>—</td><td>Additional CSS classes</td></tr>
            <tr><td><code>slot</code></td><td><code>ReactNode</code></td><td>—</td><td>The content of the description</td></tr>
        </tbody>
    </table>
</div>
