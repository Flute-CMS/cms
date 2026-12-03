<p class="cd__lead">A semantic container that provides surface-level styling through prominence variants (default, secondary, tertiary, transparent).</p>

<section class="cd-example">
    <h2 class="cd-example__title">Variants</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:16px;width:100%">
            <div style="display:flex;flex-direction:column;gap:8px">
                <p style="font-size:13px;font-weight:500;opacity:.6">Default</p>
                <x-surface variant="default" style="min-width:320px;border-radius:24px;padding:24px;display:flex;flex-direction:column;gap:8px">
                    <h3 style="font-size:16px;font-weight:600;margin:0">Surface Content</h3>
                    <p style="font-size:14px;opacity:.7;margin:0">This is a default surface variant. It uses bg-surface styling.</p>
                </x-surface>
            </div>
            <div style="display:flex;flex-direction:column;gap:8px">
                <p style="font-size:13px;font-weight:500;opacity:.6">Secondary</p>
                <x-surface variant="secondary" style="min-width:320px;border-radius:24px;padding:24px;display:flex;flex-direction:column;gap:8px">
                    <h3 style="font-size:16px;font-weight:600;margin:0">Surface Content</h3>
                    <p style="font-size:14px;opacity:.7;margin:0">This is a secondary surface variant. It uses bg-surface-secondary styling.</p>
                </x-surface>
            </div>
            <div style="display:flex;flex-direction:column;gap:8px">
                <p style="font-size:13px;font-weight:500;opacity:.6">Tertiary</p>
                <x-surface variant="tertiary" style="min-width:320px;border-radius:24px;padding:24px;display:flex;flex-direction:column;gap:8px">
                    <h3 style="font-size:16px;font-weight:600;margin:0">Surface Content</h3>
                    <p style="font-size:14px;opacity:.7;margin:0">This is a tertiary surface variant. It uses bg-surface-tertiary styling.</p>
                </x-surface>
            </div>
            <div style="display:flex;flex-direction:column;gap:8px">
                <p style="font-size:13px;font-weight:500;opacity:.6">Transparent</p>
                <x-surface variant="transparent" style="min-width:320px;border-radius:24px;padding:24px;border:1px solid var(--border);display:flex;flex-direction:column;gap:8px">
                    <h3 style="font-size:16px;font-weight:600;margin:0">Surface Content</h3>
                    <p style="font-size:14px;opacity:.7;margin:0">This is a transparent surface variant. It has no background, suitable for overlays and cards with custom backgrounds.</p>
                </x-surface>
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-surface variant="default"&gt;...&lt;/x-surface&gt;
&lt;x-surface variant="secondary"&gt;...&lt;/x-surface&gt;
&lt;x-surface variant="tertiary"&gt;...&lt;/x-surface&gt;
&lt;x-surface variant="transparent"&gt;...&lt;/x-surface&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Usage with Form Components</h2>
    <div class="cd-example__stage" style="display:block">
        <x-surface variant="default" style="max-width:420px;border-radius:24px;padding:24px;display:flex;flex-direction:column;gap:12px">
            <h3 style="font-size:16px;font-weight:600;margin:0">Contact</h3>
            <x-input name="email" placeholder="you@example.com" />
            <x-textarea name="message" placeholder="Your message..." :rows="3" />
        </x-surface>
    </div>
<pre class="cd-code"><code>&lt;x-surface variant="default"&gt;
    &lt;x-input name="email" placeholder="you@example.com" /&gt;
    &lt;x-textarea name="message" placeholder="Your message..." :rows="3" /&gt;
&lt;/x-surface&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Custom Styling</h2>
    <div class="cd-example__stage" style="display:block">
        <x-surface variant="secondary" style="border-radius:16px;padding:32px;box-shadow:0 10px 30px rgba(0,0,0,.15);max-width:420px">
            <h2 style="font-size:18px;font-weight:600;margin:0 0 8px">Custom Styled Surface</h2>
            <p style="font-size:14px;opacity:.7;margin:0">Any extra attributes (class, style) are merged onto the surface container.</p>
        </x-surface>
    </div>
<pre class="cd-code"><code>&lt;x-surface variant="secondary" class="rounded-2xl p-8 shadow-lg"&gt;
    &lt;h2&gt;Custom Styled Surface&lt;/h2&gt;
    &lt;p&gt;Content goes here&lt;/p&gt;
&lt;/x-surface&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>variant</code></td><td><code>default | secondary | tertiary | transparent</code></td><td><code>default</code></td><td>Visual prominence variant of the surface</td></tr>
            <tr><td><code>class</code></td><td><code>string</code></td><td>—</td><td>Extra classes merged onto the container</td></tr>
            <tr><td><code>slot</code></td><td><code>ReactNode</code></td><td>—</td><td>The surface content</td></tr>
        </tbody>
    </table>
</div>
