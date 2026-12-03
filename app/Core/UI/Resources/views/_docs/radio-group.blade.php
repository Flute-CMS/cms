<p class="cd__lead">A set of radio buttons where only a single option can be selected at a time.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage" style="display:block">
        <x-radio-group name="plan" legend="Plan selection">
            <x-radio value="basic" label="Basic Plan" small="Includes 100 messages per month" />
            <x-radio value="premium" label="Premium Plan" small="Includes 200 messages per month" checked />
            <x-radio value="business" label="Business Plan" small="Unlimited messages" />
        </x-radio-group>
    </div>
<pre class="cd-code"><code>&lt;x-radio-group name="plan" legend="Plan selection"&gt;
    &lt;x-radio value="basic" label="Basic Plan" small="Includes 100 messages per month" /&gt;
    &lt;x-radio value="premium" label="Premium Plan" small="Includes 200 messages per month" checked /&gt;
    &lt;x-radio value="business" label="Business Plan" small="Unlimited messages" /&gt;
&lt;/x-radio-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Controlled</h2>
    <div class="cd-example__stage" style="display:block">
        <x-radio-group name="plan-controlled" legend="Subscription plan">
            <x-radio value="starter" label="Starter" small="For side projects and small teams" />
            <x-radio value="pro" label="Pro" small="Advanced reporting and analytics" checked />
            <x-radio value="teams" label="Teams" small="Share access with up to 10 teammates" />
        </x-radio-group>
    </div>
<pre class="cd-code"><code>&lt;x-radio-group name="plan-controlled" legend="Subscription plan"&gt;
    &lt;x-radio value="starter" label="Starter" small="For side projects and small teams" /&gt;
    &lt;x-radio value="pro" label="Pro" small="Advanced reporting and analytics" checked /&gt;
    &lt;x-radio value="teams" label="Teams" small="Share access with up to 10 teammates" /&gt;
&lt;/x-radio-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Uncontrolled</h2>
    <div class="cd-example__stage" style="display:block">
        <x-radio-group name="plan-uncontrolled" legend="Subscription plan">
            <x-radio value="starter" label="Starter" small="For side projects and small teams" />
            <x-radio value="pro" label="Pro" small="Advanced reporting and analytics" checked />
            <x-radio value="teams" label="Teams" small="Share access with up to 10 teammates" />
        </x-radio-group>
    </div>
<pre class="cd-code"><code>&lt;x-radio-group name="plan-uncontrolled" legend="Subscription plan"&gt;
    &lt;x-radio value="starter" label="Starter" small="For side projects and small teams" /&gt;
    &lt;x-radio value="pro" label="Pro" small="Advanced reporting and analytics" checked /&gt;
    &lt;x-radio value="teams" label="Teams" small="Share access with up to 10 teammates" /&gt;
&lt;/x-radio-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Horizontal</h2>
    <div class="cd-example__stage" style="display:block">
        <x-radio-group name="plan-orientation" legend="Subscription plan" variant="inline">
            <x-radio value="starter" label="Starter" small="For side projects" />
            <x-radio value="pro" label="Pro" small="Advanced reporting" checked />
            <x-radio value="teams" label="Teams" small="Up to 10 teammates" />
        </x-radio-group>
    </div>
<pre class="cd-code"><code>&lt;x-radio-group name="plan-orientation" legend="Subscription plan" variant="inline"&gt;
    &lt;x-radio value="starter" label="Starter" small="For side projects" /&gt;
    &lt;x-radio value="pro" label="Pro" small="Advanced reporting" checked /&gt;
    &lt;x-radio value="teams" label="Teams" small="Up to 10 teammates" /&gt;
&lt;/x-radio-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage" style="display:block">
        <x-radio-group name="plan-disabled" legend="Subscription plan">
            <x-radio value="starter" label="Starter" small="For side projects and small teams" disabled />
            <x-radio value="pro" label="Pro" small="Advanced reporting and analytics" checked disabled />
            <x-radio value="teams" label="Teams" small="Share access with up to 10 teammates" disabled />
        </x-radio-group>
    </div>
<pre class="cd-code"><code>&lt;x-radio-group name="plan-disabled" legend="Subscription plan"&gt;
    &lt;x-radio value="starter" label="Starter" small="For side projects and small teams" disabled /&gt;
    &lt;x-radio value="pro" label="Pro" small="Advanced reporting and analytics" checked disabled /&gt;
    &lt;x-radio value="teams" label="Teams" small="Share access with up to 10 teammates" disabled /&gt;
&lt;/x-radio-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Validation</h2>
    <div class="cd-example__stage" style="display:block">
        <x-radio-group name="plan-validation" legend="Subscription plan">
            <x-radio value="starter" label="Starter" small="For side projects and small teams" invalid />
            <x-radio value="pro" label="Pro" small="Advanced reporting and analytics" invalid />
            <x-radio value="teams" label="Teams" small="Share access with up to 10 teammates" invalid
                     error="Choose a subscription before continuing." />
        </x-radio-group>
    </div>
<pre class="cd-code"><code>&lt;x-radio-group name="plan-validation" legend="Subscription plan"&gt;
    &lt;x-radio value="starter" label="Starter" small="For side projects and small teams" invalid /&gt;
    &lt;x-radio value="pro" label="Pro" small="Advanced reporting and analytics" invalid /&gt;
    &lt;x-radio value="teams" label="Teams" small="Share access with up to 10 teammates" invalid
             error="Choose a subscription before continuing." /&gt;
&lt;/x-radio-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Variants</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:32px">
            <x-radio-group name="primary-plan" legend="Primary variant">
                <x-radio value="option1" label="Option 1" small="Standard styling with default background" checked />
                <x-radio value="option2" label="Option 2" small="Another option with primary styling" />
            </x-radio-group>
            <x-radio-group name="secondary-plan" legend="Secondary variant">
                <x-radio value="option1" label="Option 1" small="Lower emphasis variant for use in surfaces" checked />
                <x-radio value="option2" label="Option 2" small="Another option with secondary styling" />
            </x-radio-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-radio-group name="primary-plan" legend="Primary variant"&gt;
    &lt;x-radio value="option1" label="Option 1" small="Standard styling with default background" checked /&gt;
    &lt;x-radio value="option2" label="Option 2" small="Another option with primary styling" /&gt;
&lt;/x-radio-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">On Surface</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="background:var(--surface, rgba(120,120,120,.08));border-radius:24px;padding:24px">
            <x-radio-group name="plan-on-surface" legend="Plan selection">
                <x-radio value="basic" label="Basic Plan" small="Includes 100 messages per month" />
                <x-radio value="premium" label="Premium Plan" small="Includes 200 messages per month" checked />
                <x-radio value="business" label="Business Plan" small="Unlimited messages" />
            </x-radio-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;div class="surface"&gt;
    &lt;x-radio-group name="plan-on-surface" legend="Plan selection"&gt;
        &lt;x-radio value="basic" label="Basic Plan" small="Includes 100 messages per month" /&gt;
        &lt;x-radio value="premium" label="Premium Plan" small="Includes 200 messages per month" checked /&gt;
        &lt;x-radio value="business" label="Business Plan" small="Unlimited messages" /&gt;
    &lt;/x-radio-group&gt;
&lt;/div&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Delivery &amp; Payment</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:24px;max-width:32rem">
            <x-radio-group name="delivery" legend="Delivery method">
                <x-radio value="standard" label="Standard — $5.00" small="4-10 business days" />
                <x-radio value="express" label="Express — $16.00" small="2-5 business days" checked />
                <x-radio value="super-fast" label="Super Fast — $25.00" small="1 business day" />
            </x-radio-group>
            <x-radio-group name="payment" legend="Payment method">
                <x-radio value="mastercard" label="**** 8304" small="Exp. on 01/2026" />
                <x-radio value="visa" label="**** 0123" small="Exp. on 01/2026" checked />
                <x-radio value="paypal" label="PayPal" small="Pay with PayPal" />
            </x-radio-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-radio-group name="delivery" legend="Delivery method"&gt;
    &lt;x-radio value="standard" label="Standard — $5.00" small="4-10 business days" /&gt;
    &lt;x-radio value="express" label="Express — $16.00" small="2-5 business days" checked /&gt;
    &lt;x-radio value="super-fast" label="Super Fast — $25.00" small="1 business day" /&gt;
&lt;/x-radio-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Custom Indicator</h2>
    <div class="cd-example__stage" style="display:block">
        <x-radio-group name="plan-custom-indicator" legend="Plan selection">
            <x-radio value="basic" label="Basic Plan" small="Includes 100 messages per month" />
            <x-radio value="premium" label="Premium Plan" small="Includes 200 messages per month" checked />
            <x-radio value="business" label="Business Plan" small="Unlimited messages" />
        </x-radio-group>
    </div>
<pre class="cd-code"><code>&lt;x-radio-group name="plan-custom-indicator" legend="Plan selection"&gt;
    &lt;x-radio value="basic" label="Basic Plan" small="Includes 100 messages per month" /&gt;
    &lt;x-radio value="premium" label="Premium Plan" small="Includes 200 messages per month" checked /&gt;
    &lt;x-radio value="business" label="Business Plan" small="Unlimited messages" /&gt;
&lt;/x-radio-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Custom Render Function</h2>
    <div class="cd-example__stage" style="display:block">
        <x-radio-group name="plan-custom-render" legend="Plan selection" data-custom="foo">
            <x-radio value="basic" label="Basic Plan" small="Includes 100 messages per month" />
            <x-radio value="premium" label="Premium Plan" small="Includes 200 messages per month" checked />
            <x-radio value="business" label="Business Plan" small="Unlimited messages" />
        </x-radio-group>
    </div>
<pre class="cd-code"><code>&lt;x-radio-group name="plan-custom-render" legend="Plan selection" data-custom="foo"&gt;
    &lt;x-radio value="basic" label="Basic Plan" small="Includes 100 messages per month" /&gt;
    &lt;x-radio value="premium" label="Premium Plan" small="Includes 200 messages per month" checked /&gt;
    &lt;x-radio value="business" label="Business Plan" small="Unlimited messages" /&gt;
&lt;/x-radio-group&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <h3 style="margin:0 0 8px;font-size:14px;opacity:.7">&lt;x-radio-group&gt;</h3>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td>—</td><td>Shared field name for the group (inherited by each radio)</td></tr>
            <tr><td><code>legend</code></td><td><code>string</code></td><td><code>null</code></td><td>Group label rendered as a fieldset legend</td></tr>
            <tr><td><code>variant</code></td><td><code>inline</code></td><td><code>null</code></td><td>Set to <code>inline</code> for horizontal orientation</td></tr>
        </tbody>
    </table>
    <h3 style="margin:16px 0 8px;font-size:14px;opacity:.7">&lt;x-radio&gt;</h3>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>value</code></td><td><code>string</code></td><td>—</td><td>Submitted value of the option</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td>—</td><td>Option label (HTML allowed)</td></tr>
            <tr><td><code>small</code></td><td><code>string</code></td><td><code>null</code></td><td>Secondary description under the label</td></tr>
            <tr><td><code>checked</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether this option is selected</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether this option is disabled</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Render in the invalid/error state</td></tr>
            <tr><td><code>error</code></td><td><code>string</code></td><td><code>null</code></td><td>Server-rendered error message for the group</td></tr>
        </tbody>
    </table>
</div>
