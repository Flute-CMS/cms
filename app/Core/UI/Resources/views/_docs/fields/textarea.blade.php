<p class="cd__lead">A multi-line text input for longer free-form content, with primary and secondary variants.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Basic</h2>
    <div class="cd-example__stage">
        <x-fields.textarea aria-label="Quick project update" placeholder="Share a quick project update..." rows="5" style="width:24rem;max-width:100%" />
    </div>
<pre class="cd-code"><code>&lt;x-fields.textarea placeholder="Share a quick project update..." rows="5" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Controlled</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:24rem;max-width:100%;display:flex;flex-direction:column;gap:8px">
            <x-fields.textarea aria-label="Announcement" placeholder="Compose an announcement..." value="We are shipping the new textarea today." />
            <x-description>Characters: 39 / 280</x-description>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-fields.textarea placeholder="Compose an announcement..." value="..." /&gt;
&lt;x-description&gt;Characters: 39 / 280&lt;/x-description&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Variants</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:280px;max-width:100%;display:flex;flex-direction:column;gap:8px">
            <x-fields.textarea full-width variant="primary" placeholder="Primary textarea" rows="3" />
            <x-fields.textarea full-width variant="secondary" placeholder="Secondary textarea" rows="3" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-fields.textarea full-width variant="primary" placeholder="Primary textarea" /&gt;
&lt;x-fields.textarea full-width variant="secondary" placeholder="Secondary textarea" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Rows</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:24rem;max-width:100%;display:flex;flex-direction:column;gap:16px">
            <div style="display:flex;flex-direction:column;gap:8px">
                <x-label for="textarea-rows-3">Short feedback</x-label>
                <x-fields.textarea id="textarea-rows-3" aria-label="Short feedback" placeholder="This week's highlights..." rows="3" />
            </div>
            <div style="display:flex;flex-direction:column;gap:8px">
                <x-label for="textarea-rows-6">Detailed notes</x-label>
                <x-fields.textarea id="textarea-rows-6" aria-label="Detailed notes" placeholder="Write out the full meeting notes..." rows="6" style="resize:vertical" />
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-label for="fb"&gt;Short feedback&lt;/x-label&gt;
&lt;x-fields.textarea id="fb" placeholder="This week's highlights..." rows="3" /&gt;

&lt;x-label for="notes"&gt;Detailed notes&lt;/x-label&gt;
&lt;x-fields.textarea id="notes" placeholder="..." rows="6" style="resize:vertical" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Full Width</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:400px;max-width:100%">
            <x-fields.textarea full-width placeholder="Full width textarea" rows="4" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-fields.textarea full-width placeholder="Full width textarea" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">On Surface</h2>
    <div class="cd-example__stage" style="display:block">
        <x-surface variant="secondary" style="width:100%;border-radius:24px;padding:24px">
            <x-fields.textarea full-width variant="secondary" placeholder="Describe your product" rows="4" style="min-width:280px" />
        </x-surface>
    </div>
<pre class="cd-code"><code>&lt;x-surface variant="secondary"&gt;
    &lt;x-fields.textarea full-width variant="secondary" placeholder="Describe your product" /&gt;
&lt;/x-surface&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">States</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:24rem;max-width:100%;display:flex;flex-direction:column;gap:12px">
            <x-fields.textarea full-width placeholder="Read only" value="This textarea is read only." read-only rows="2" />
            <x-fields.textarea full-width invalid placeholder="Invalid state" value="Something is off here." rows="2" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-fields.textarea read-only value="..." /&gt;
&lt;x-fields.textarea invalid value="..." /&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>''</code></td><td>Field name, also used as the default id and data-field key</td></tr>
            <tr><td><code>value</code></td><td><code>string</code></td><td><code>''</code></td><td>Initial content (falls back to slot when empty)</td></tr>
            <tr><td><code>rows</code></td><td><code>number</code></td><td><code>4</code></td><td>Visible number of text lines</td></tr>
            <tr><td><code>variant</code></td><td><code>primary | secondary</code></td><td><code>primary</code></td><td>Visual style variant</td></tr>
            <tr><td><code>fullWidth</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Take full width of the container</td></tr>
            <tr><td><code>readOnly</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Render disabled/read-only (also honours native <code>disabled</code>)</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Mark the field as invalid for validation styling</td></tr>
            <tr><td><code>placeholder</code></td><td><code>string</code></td><td>—</td><td>Passed through to the native textarea</td></tr>
            <tr><td><code>id</code></td><td><code>string</code></td><td><code>name</code></td><td>Element id, pair with a <code>&lt;x-label for&gt;</code></td></tr>
        </tbody>
    </table>
</div>
