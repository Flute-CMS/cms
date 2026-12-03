<p class="cd__lead">A collapsible section with a header trigger and a panel that wraps the content.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:100%;max-width:28rem;margin:0 auto">
            <x-disclosure open>
                <x-slot:label><x-icon path="sl.linear.qr-code" /> Preview on mobile</x-slot:label>
                <div style="display:flex;flex-direction:column;align-items:center;gap:12px;text-align:center">
                    <p style="font-size:14px;color:var(--muted,#888)">Scan this QR code with your camera app to preview the native components.</p>
                    <img alt="Mobile preview QR code" src="https://api.qrserver.com/v1/create-qr-code/?size=216x216&data=https%3A%2F%2Fexample.com" style="aspect-ratio:1/1;width:100%;max-width:13.5rem;object-fit:cover" />
                    <p style="font-size:14px;color:var(--muted,#888)">A mobile runtime must be installed on your device.</p>
                    <x-button><x-icon path="sl.linear.smartphone" /> Download the app</x-button>
                </div>
            </x-disclosure>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-disclosure open&gt;
    &lt;x-slot:label&gt;&lt;x-icon path="sl.linear.qr-code" /&gt; Preview on mobile&lt;/x-slot:label&gt;
    &lt;p&gt;Scan this QR code with your camera app to preview the components.&lt;/p&gt;
    &lt;img alt="Mobile preview QR code" src="/qr-code-native.png" /&gt;
    &lt;x-button&gt;&lt;x-icon path="sl.linear.smartphone" /&gt; Download the app&lt;/x-button&gt;
&lt;/x-disclosure&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Anatomy</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:100%;max-width:28rem;margin:0 auto">
            <x-disclosure label="Click to expand">
                <p>The trigger, chevron indicator and animated content panel are all built into the component. Pass the header via the <code>label</code> slot and the panel body as the default slot.</p>
            </x-disclosure>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-disclosure label="Click to expand"&gt;
    &lt;p&gt;Panel content goes here.&lt;/p&gt;
&lt;/x-disclosure&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Default Expanded</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:100%;max-width:28rem;margin:0 auto">
            <x-disclosure label="Shipping information" open>
                <p>Standard delivery takes 3–5 business days. Express delivery is available at checkout.</p>
            </x-disclosure>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-disclosure label="Shipping information" open&gt;
    &lt;p&gt;Standard delivery takes 3–5 business days.&lt;/p&gt;
&lt;/x-disclosure&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:100%;max-width:28rem;margin:0 auto">
            <x-disclosure label="Locked section" disabled>
                <p>This content cannot be toggled.</p>
            </x-disclosure>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-disclosure label="Locked section" disabled&gt;
    &lt;p&gt;This content cannot be toggled.&lt;/p&gt;
&lt;/x-disclosure&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Group</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:100%;max-width:28rem;margin:0 auto">
            <x-disclosure-group>
                <x-disclosure label="What is the UI kit?" open>
                    <p>A set of native Blade components for forms, overlays, and display.</p>
                </x-disclosure>
                <x-disclosure label="Is it free?">
                    <p>Yes, it ships with the CMS and is free to use.</p>
                </x-disclosure>
                <x-disclosure label="How do I install it?">
                    <p>Nothing extra — just use the <code>&lt;x-*&gt;</code> tags.</p>
                </x-disclosure>
            </x-disclosure-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-disclosure-group&gt;
    &lt;x-disclosure label="What is the UI kit?" open&gt;...&lt;/x-disclosure&gt;
    &lt;x-disclosure label="Is it free?"&gt;...&lt;/x-disclosure&gt;
    &lt;x-disclosure label="How do I install it?"&gt;...&lt;/x-disclosure&gt;
&lt;/x-disclosure-group&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>label</code></td><td><code>string | slot</code></td><td>—</td><td>Header content shown in the trigger row</td></tr>
            <tr><td><code>open</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the panel starts expanded</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the trigger is disabled</td></tr>
        </tbody>
    </table>
    <p style="margin-top:12px;font-size:13px;color:var(--muted,#888)">The default slot is the collapsible panel body. The chevron indicator, focus/expanded states and animation are built in.</p>
</div>
