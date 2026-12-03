<p class="cd__lead">A one-time-code field split into single-character slots, for verification and 2FA flows.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:280px;max-width:100%;display:flex;flex-direction:column;gap:8px">
            <x-label>Verify account</x-label>
            <x-description>We've sent a code to a****@gmail.com</x-description>
            <x-fields.otp-input name="otp" groups="3,3" />
            <div style="display:flex;align-items:center;gap:5px;padding-top:4px">
                <x-description>Didn't receive a code?</x-description>
                <x-link href="#">Resend</x-link>
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-label&gt;Verify account&lt;/x-label&gt;
&lt;x-description&gt;We've sent a code to a****@gmail.com&lt;/x-description&gt;
&lt;x-fields.otp-input name="otp" groups="3,3" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Four Digits</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:280px;max-width:100%;display:flex;flex-direction:column;gap:8px">
            <x-label>Enter PIN</x-label>
            <x-fields.otp-input name="pin" length="4" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-label&gt;Enter PIN&lt;/x-label&gt;
&lt;x-fields.otp-input name="pin" length="4" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Grouping</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:16px">
            <x-fields.otp-input name="otp-single" length="6" />
            <x-fields.otp-input name="otp-split" groups="3,3" />
            <x-fields.otp-input name="otp-triple" groups="2,2,2" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-fields.otp-input length="6" /&gt;
&lt;x-fields.otp-input groups="3,3" /&gt;
&lt;x-fields.otp-input groups="2,2,2" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Variants</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:24px">
            <div style="display:flex;flex-direction:column;gap:8px">
                <x-label>Primary variant</x-label>
                <x-fields.otp-input name="otp-primary" groups="3,3" />
            </div>
            <div style="display:flex;flex-direction:column;gap:8px">
                <x-label>Secondary variant</x-label>
                <x-fields.otp-input name="otp-secondary" groups="3,3" variant="secondary" />
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-fields.otp-input groups="3,3" /&gt;
&lt;x-fields.otp-input groups="3,3" variant="secondary" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">On Surface</h2>
    <div class="cd-example__stage" style="display:block">
        <x-surface variant="secondary" style="display:flex;flex-direction:column;gap:8px;border-radius:24px;padding:24px;width:320px;max-width:100%">
            <x-label>Verify account</x-label>
            <x-description>We've sent a code to a****@gmail.com</x-description>
            <x-fields.otp-input name="otp-surface" groups="3,3" variant="secondary" />
            <div style="display:flex;align-items:center;gap:5px;padding-top:4px">
                <x-description>Didn't receive a code?</x-description>
                <x-link href="#">Resend</x-link>
            </div>
        </x-surface>
    </div>
<pre class="cd-code"><code>&lt;x-surface variant="secondary"&gt;
    &lt;x-label&gt;Verify account&lt;/x-label&gt;
    &lt;x-fields.otp-input groups="3,3" variant="secondary" /&gt;
&lt;/x-surface&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:280px;max-width:100%;display:flex;flex-direction:column;gap:8px">
            <x-label disabled>Verify account</x-label>
            <x-description>Code verification is currently disabled</x-description>
            <x-fields.otp-input name="otp-disabled" groups="3,3" disabled />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-label disabled&gt;Verify account&lt;/x-label&gt;
&lt;x-fields.otp-input groups="3,3" disabled /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Validation</h2>
    <div class="cd-example__stage" style="display:block">
        <form style="width:280px;max-width:100%;display:flex;flex-direction:column;gap:8px">
            <x-label>Verify account</x-label>
            <x-description>Hint: The code is 123456</x-description>
            <x-fields.otp-input name="code" groups="3,3" />
            <x-button submit>Submit</x-button>
        </form>
    </div>
<pre class="cd-code"><code>&lt;form&gt;
    &lt;x-label&gt;Verify account&lt;/x-label&gt;
    &lt;x-fields.otp-input name="code" groups="3,3" /&gt;
    &lt;x-button submit&gt;Submit&lt;/x-button&gt;
&lt;/form&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Form Example</h2>
    <div class="cd-example__stage" style="display:block">
        <form style="width:280px;max-width:100%;display:flex;flex-direction:column;gap:16px">
            <div style="display:flex;flex-direction:column;gap:8px">
                <x-label>Two-factor authentication</x-label>
                <x-description>Enter the 6-digit code from your authenticator app</x-description>
                <x-fields.otp-input name="tfa" groups="3,3" />
            </div>
            <x-button submit block><x-icon path="sl.linear.shield-check" /> Verify</x-button>
            <div style="display:flex;align-items:center;justify-content:center;gap:4px">
                <x-description>Having trouble?</x-description>
                <x-link href="#">Use backup code</x-link>
            </div>
        </form>
    </div>
<pre class="cd-code"><code>&lt;form&gt;
    &lt;x-label&gt;Two-factor authentication&lt;/x-label&gt;
    &lt;x-fields.otp-input name="tfa" groups="3,3" /&gt;
    &lt;x-button submit block&gt;Verify&lt;/x-button&gt;
&lt;/form&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>otp</code></td><td>Name of the hidden field that carries the joined value</td></tr>
            <tr><td><code>length</code></td><td><code>int</code></td><td><code>6</code></td><td>Number of slots (ignored when <code>groups</code> is set)</td></tr>
            <tr><td><code>groups</code></td><td><code>string | int[]</code></td><td>—</td><td>Slot-group sizes, e.g. <code>"3,3"</code> renders 123-456 with separators</td></tr>
            <tr><td><code>value</code></td><td><code>string</code></td><td><code>''</code></td><td>Prefilled code</td></tr>
            <tr><td><code>variant</code></td><td><code>primary | secondary</code></td><td><code>primary</code></td><td>Visual style; <code>secondary</code> suits placement on a surface</td></tr>
        </tbody>
    </table>
</div>
