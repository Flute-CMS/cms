<p class="cd__lead">Group related input controls with prefix and suffix elements for enhanced form fields.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:280px">
            <div class="cd-lbl">Email address</div>
            <x-input-group label="Email address" placeholder="name@email.com">
                <x-slot:prefix><x-icon path="sl.linear.letter" /></x-slot:prefix>
            </x-input-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-input-group label="Email address" placeholder="name@email.com"&gt;
    &lt;x-slot:prefix&gt;&lt;x-icon path="sl.linear.letter" /&gt;&lt;/x-slot:prefix&gt;
&lt;/x-input-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Prefix Icon</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:280px">
            <div class="cd-lbl">Email address</div>
            <x-input-group label="Email address" placeholder="name@email.com">
                <x-slot:prefix><x-icon path="sl.linear.letter" /></x-slot:prefix>
            </x-input-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-input-group label="Email address" placeholder="name@email.com"&gt;
    &lt;x-slot:prefix&gt;&lt;x-icon path="sl.linear.letter" /&gt;&lt;/x-slot:prefix&gt;
&lt;/x-input-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Suffix Icon</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:280px">
            <div class="cd-lbl">Email address</div>
            <x-input-group label="Email address" placeholder="name@email.com">
                <x-slot:suffix><x-icon path="sl.linear.letter" /></x-slot:suffix>
            </x-input-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-input-group label="Email address" placeholder="name@email.com"&gt;
    &lt;x-slot:suffix&gt;&lt;x-icon path="sl.linear.letter" /&gt;&lt;/x-slot:suffix&gt;
&lt;/x-input-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Prefix and Suffix</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:280px">
            <div class="cd-lbl">Set a price</div>
            <x-input-group label="Set a price" type="number" value="10">
                <x-slot:prefix>$</x-slot:prefix>
                <x-slot:suffix>USD</x-slot:suffix>
            </x-input-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-input-group label="Set a price" type="number" value="10"&gt;
    &lt;x-slot:prefix&gt;$&lt;/x-slot:prefix&gt;
    &lt;x-slot:suffix&gt;USD&lt;/x-slot:suffix&gt;
&lt;/x-input-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Text Prefix</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:280px">
            <div class="cd-lbl">Website</div>
            <x-input-group label="Website" value="acme.com">
                <x-slot:prefix>https://</x-slot:prefix>
            </x-input-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-input-group label="Website" value="acme.com"&gt;
    &lt;x-slot:prefix&gt;https://&lt;/x-slot:prefix&gt;
&lt;/x-input-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Text Suffix</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:280px">
            <div class="cd-lbl">Website</div>
            <x-input-group label="Website" value="acme">
                <x-slot:suffix>.com</x-slot:suffix>
            </x-input-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-input-group label="Website" value="acme"&gt;
    &lt;x-slot:suffix&gt;.com&lt;/x-slot:suffix&gt;
&lt;/x-input-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Icon Prefix and Text Suffix</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:280px">
            <div class="cd-lbl">Website</div>
            <x-input-group label="Website" value="acme">
                <x-slot:prefix><x-icon path="sl.linear.global" /></x-slot:prefix>
                <x-slot:suffix>.com</x-slot:suffix>
            </x-input-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-input-group label="Website" value="acme"&gt;
    &lt;x-slot:prefix&gt;&lt;x-icon path="sl.linear.global" /&gt;&lt;/x-slot:prefix&gt;
    &lt;x-slot:suffix&gt;.com&lt;/x-slot:suffix&gt;
&lt;/x-input-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Copy Button Suffix</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:280px">
            <div class="cd-lbl">Website</div>
            <x-input-group label="Website" value="acme.com">
                <x-slot:suffix><x-button icon-only type="ghost" size="sm" aria-label="Copy"><x-icon path="sl.linear.copy" /></x-button></x-slot:suffix>
            </x-input-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-input-group label="Website" value="acme.com"&gt;
    &lt;x-slot:suffix&gt;&lt;x-button icon-only type="ghost" size="sm"&gt;&lt;x-icon path="sl.linear.copy" /&gt;&lt;/x-button&gt;&lt;/x-slot:suffix&gt;
&lt;/x-input-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Icon Prefix and Copy Button</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:280px">
            <div class="cd-lbl">Website</div>
            <x-input-group label="Website" value="acme.com">
                <x-slot:prefix><x-icon path="sl.linear.global" /></x-slot:prefix>
                <x-slot:suffix><x-button icon-only type="ghost" size="sm" aria-label="Copy"><x-icon path="sl.linear.copy" /></x-button></x-slot:suffix>
            </x-input-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-input-group label="Website" value="acme.com"&gt;
    &lt;x-slot:prefix&gt;&lt;x-icon path="sl.linear.global" /&gt;&lt;/x-slot:prefix&gt;
    &lt;x-slot:suffix&gt;&lt;x-button icon-only type="ghost" size="sm"&gt;&lt;x-icon path="sl.linear.copy" /&gt;&lt;/x-button&gt;&lt;/x-slot:suffix&gt;
&lt;/x-input-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Password Toggle</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:280px">
            <div class="cd-lbl">Password</div>
            <x-input-group label="Password" type="password" value="87$2h.3diua">
                <x-slot:suffix><x-button icon-only type="ghost" size="sm" aria-label="Show password"><x-icon path="sl.linear.eye-closed" /></x-button></x-slot:suffix>
            </x-input-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-input-group label="Password" type="password" value="..."&gt;
    &lt;x-slot:suffix&gt;&lt;x-button icon-only type="ghost" size="sm"&gt;&lt;x-icon path="sl.linear.eye-closed" /&gt;&lt;/x-button&gt;&lt;/x-slot:suffix&gt;
&lt;/x-input-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Loading State</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:280px">
            <x-input-group label="Status" value="Sending...">
                <x-slot:suffix><x-spinner size="sm" /></x-slot:suffix>
            </x-input-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-input-group label="Status" value="Sending..."&gt;
    &lt;x-slot:suffix&gt;&lt;x-spinner size="sm" /&gt;&lt;/x-slot:suffix&gt;
&lt;/x-input-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Keyboard Shortcut</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:280px">
            <x-input-group label="Command" placeholder="Command">
                <x-slot:suffix><x-kbd abbr="Command">⌘ K</x-kbd></x-slot:suffix>
            </x-input-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-input-group label="Command" placeholder="Command"&gt;
    &lt;x-slot:suffix&gt;&lt;x-kbd abbr="Command"&gt;⌘ K&lt;/x-kbd&gt;&lt;/x-slot:suffix&gt;
&lt;/x-input-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Badge Suffix</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:280px">
            <x-input-group label="Email address" placeholder="Email address">
                <x-slot:suffix><x-chip type="accent" soft size="md">Pro</x-chip></x-slot:suffix>
            </x-input-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-input-group label="Email address" placeholder="Email address"&gt;
    &lt;x-slot:suffix&gt;&lt;x-chip type="accent" soft size="md"&gt;Pro&lt;/x-chip&gt;&lt;/x-slot:suffix&gt;
&lt;/x-input-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Required Field</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:280px;display:flex;flex-direction:column;gap:16px">
            <div>
                <div class="cd-lbl">Email address <span class="cd-req">*</span></div>
                <x-input-group label="Email address" placeholder="name@email.com" required>
                    <x-slot:prefix><x-icon path="sl.linear.letter" /></x-slot:prefix>
                </x-input-group>
            </div>
            <div>
                <div class="cd-lbl">Set a price <span class="cd-req">*</span></div>
                <x-input-group label="Set a price" type="number" placeholder="0" required>
                    <x-slot:prefix>$</x-slot:prefix>
                    <x-slot:suffix>USD</x-slot:suffix>
                </x-input-group>
                <div class="cd-hint">What customers would pay</div>
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-input-group label="Email address" placeholder="name@email.com" required&gt;
    &lt;x-slot:prefix&gt;&lt;x-icon path="sl.linear.letter" /&gt;&lt;/x-slot:prefix&gt;
&lt;/x-input-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Validation</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:280px;display:flex;flex-direction:column;gap:16px">
            <div>
                <div class="cd-lbl">Email address</div>
                <x-input-group label="Email address" placeholder="name@email.com" invalid>
                    <x-slot:prefix><x-icon path="sl.linear.letter" /></x-slot:prefix>
                </x-input-group>
                <div class="cd-err">Please enter a valid email address</div>
            </div>
            <div>
                <div class="cd-lbl">Set a price</div>
                <x-input-group label="Set a price" type="number" placeholder="0" invalid>
                    <x-slot:prefix>$</x-slot:prefix>
                    <x-slot:suffix>USD</x-slot:suffix>
                </x-input-group>
                <div class="cd-err">Price must be greater than 0</div>
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-input-group label="Email address" placeholder="name@email.com" invalid&gt;
    &lt;x-slot:prefix&gt;&lt;x-icon path="sl.linear.letter" /&gt;&lt;/x-slot:prefix&gt;
&lt;/x-input-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled State</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="max-width:280px;display:flex;flex-direction:column;gap:16px">
            <div>
                <div class="cd-lbl">Email address</div>
                <x-input-group label="Email address" value="name@email.com" disabled>
                    <x-slot:prefix><x-icon path="sl.linear.letter" /></x-slot:prefix>
                </x-input-group>
            </div>
            <div>
                <div class="cd-lbl">Set a price</div>
                <x-input-group label="Set a price" type="number" value="10" disabled>
                    <x-slot:prefix>$</x-slot:prefix>
                    <x-slot:suffix>USD</x-slot:suffix>
                </x-input-group>
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-input-group label="Email address" value="name@email.com" disabled&gt;
    &lt;x-slot:prefix&gt;&lt;x-icon path="sl.linear.letter" /&gt;&lt;/x-slot:prefix&gt;
&lt;/x-input-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Full Width</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:400px;max-width:100%;display:flex;flex-direction:column;gap:16px">
            <div>
                <div class="cd-lbl">Email address</div>
                <x-input-group label="Email address" placeholder="name@email.com" full-width>
                    <x-slot:prefix><x-icon path="sl.linear.letter" /></x-slot:prefix>
                </x-input-group>
            </div>
            <div>
                <div class="cd-lbl">Password</div>
                <x-input-group label="Password" type="password" placeholder="Enter password" full-width>
                    <x-slot:suffix><x-icon path="sl.linear.eye" /></x-slot:suffix>
                </x-input-group>
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-input-group label="Email address" placeholder="name@email.com" full-width&gt;
    &lt;x-slot:prefix&gt;&lt;x-icon path="sl.linear.letter" /&gt;&lt;/x-slot:prefix&gt;
&lt;/x-input-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Variants</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:280px;max-width:100%;display:flex;flex-direction:column;gap:16px">
            <div>
                <div class="cd-lbl">Primary variant</div>
                <x-input-group label="Primary variant" variant="primary" placeholder="name@email.com">
                    <x-slot:prefix><x-icon path="sl.linear.letter" /></x-slot:prefix>
                </x-input-group>
            </div>
            <div>
                <div class="cd-lbl">Secondary variant</div>
                <x-input-group label="Secondary variant" variant="secondary" placeholder="name@email.com">
                    <x-slot:prefix><x-icon path="sl.linear.letter" /></x-slot:prefix>
                </x-input-group>
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-input-group variant="primary"&gt; ... &lt;/x-input-group&gt;
&lt;x-input-group variant="secondary"&gt; ... &lt;/x-input-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">In Surface</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="background:var(--surface-2,rgba(127,127,127,.08));border-radius:16px;padding:24px;max-width:340px">
            <div class="cd-lbl">Email address</div>
            <x-input-group label="Email address" variant="secondary" placeholder="name@email.com">
                <x-slot:prefix><x-icon path="sl.linear.letter" /></x-slot:prefix>
            </x-input-group>
            <div class="cd-hint">We'll never share this with anyone else</div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-input-group label="Email address" variant="secondary" placeholder="name@email.com"&gt;
    &lt;x-slot:prefix&gt;&lt;x-icon path="sl.linear.letter" /&gt;&lt;/x-slot:prefix&gt;
&lt;/x-input-group&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With TextArea</h2>
    <div class="cd-example__stage" style="display:block">
        {{-- Vendor :has(textarea) only top-aligns; column (prefix/textarea/suffix) is set here. --}}
        <div style="width:100%;max-width:520px">
            <x-input-group label="Prompt input" type="textarea" full-width composer placeholder="Assign tasks or ask anything..." rows="5">
                <x-slot:prefix><span style="display:flex;padding:0 12px"><x-button type="outline" size="sm"><x-icon path="sl.linear.mention-circle" /> Add Context</x-button></span></x-slot:prefix>
                <x-slot:suffix>
                    <span style="display:flex;width:100%;align-items:center;gap:6px;padding:0 12px">
                        <x-button icon-only type="tertiary" size="sm" aria-label="Attach file"><x-icon path="tb.outline.plus" /></x-button>
                        <x-button icon-only type="tertiary" size="sm" aria-label="Connect apps"><x-icon path="sl.linear.plug-circle" /></x-button>
                        <span style="margin-left:auto;display:flex;gap:6px">
                            <x-button icon-only type="ghost" size="sm" aria-label="Voice input"><x-icon path="sl.linear.microphone" /></x-button>
                            <x-button icon-only size="sm" aria-label="Send prompt"><x-icon path="sl.linear.arrow-up" /></x-button>
                        </span>
                    </span>
                </x-slot:suffix>
            </x-input-group>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-input-group label="Prompt input" type="textarea" full-width rows="5"
    placeholder="Assign tasks or ask anything..."&gt;
    &lt;x-slot:prefix&gt;&lt;x-button type="outline" size="sm"&gt;&lt;x-icon path="sl.linear.mention-circle" /&gt; Add Context&lt;/x-button&gt;&lt;/x-slot:prefix&gt;
    &lt;x-slot:suffix&gt; ... toolbar buttons ... &lt;/x-slot:suffix&gt;
&lt;/x-input-group&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>''</code></td><td>Form field name of the control</td></tr>
            <tr><td><code>value</code></td><td><code>string</code></td><td><code>''</code></td><td>Value of the input / textarea</td></tr>
            <tr><td><code>type</code></td><td><code>text | password | number | email | textarea | …</code></td><td><code>text</code></td><td>Control type; <code>textarea</code> renders a multi-line control</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td><code>null</code></td><td>Accessible label (sets <code>aria-label</code>)</td></tr>
            <tr><td><code>prefix</code></td><td><code>slot</code></td><td><code>null</code></td><td>Content shown before the input</td></tr>
            <tr><td><code>suffix</code></td><td><code>slot</code></td><td><code>null</code></td><td>Content shown after the input</td></tr>
            <tr><td><code>variant</code></td><td><code>primary | secondary</code></td><td><code>primary</code></td><td>Visual style; <code>secondary</code> suits surfaces</td></tr>
            <tr><td><code>fullWidth</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Take full width of the container</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Mark the field invalid</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Disable the control</td></tr>
        </tbody>
    </table>
    <p style="font-size:13px;opacity:.7;margin-top:8px">Extra attributes (<code>placeholder</code>, <code>rows</code>, <code>required</code>…) pass through to the underlying <code>input</code>/<code>textarea</code>.</p>
</div>

<style>
.cd-lbl{font-size:14px;font-weight:500;margin-bottom:6px}
.cd-hint{font-size:13px;opacity:.7;margin-top:6px}
.cd-err{font-size:13px;color:var(--danger,#e5484d);margin-top:6px}
.cd-req{color:var(--danger,#e5484d)}
</style>
