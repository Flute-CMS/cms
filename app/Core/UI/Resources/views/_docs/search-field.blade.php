<p class="cd__lead">A search input with a built-in search icon, clear button, label, description and validation states.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Basic</h2>
    <div class="cd-example__stage">
        <x-search-field name="search" label="Search" placeholder="Search..." style="width:280px" />
    </div>
<pre class="cd-code"><code>&lt;x-search-field name="search" label="Search" placeholder="Search..." /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Description</h2>
    <div class="cd-example__stage" style="flex-direction:column;align-items:flex-start;gap:16px">
        <x-search-field name="search-products" label="Search products" placeholder="Search products..." description="Enter keywords to search for products" style="width:280px" />
        <x-search-field name="search-users" label="Search users" placeholder="Search users..." description="Search by name, email, or username" style="width:280px" />
    </div>
<pre class="cd-code"><code>&lt;x-search-field name="search-products" label="Search products"
    placeholder="Search products..."
    description="Enter keywords to search for products" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Value</h2>
    <div class="cd-example__stage">
        <x-search-field name="search-value" label="Search" value="example query" placeholder="Search..." description="Prefilled value" style="width:280px" />
    </div>
<pre class="cd-code"><code>&lt;x-search-field name="search" label="Search" value="example query"
    placeholder="Search..." /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Required</h2>
    <div class="cd-example__stage" style="flex-direction:column;align-items:flex-start;gap:16px">
        <x-search-field name="req-search" label="Search" required placeholder="Search..." style="width:280px" />
        <x-search-field name="req-query" label="Search query" required placeholder="Enter search query..." description="Minimum 3 characters required" style="width:280px" />
    </div>
<pre class="cd-code"><code>&lt;x-search-field name="search" label="Search" required placeholder="Search..." /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage" style="flex-direction:column;align-items:flex-start;gap:16px">
        <x-search-field name="dis-search" label="Search" disabled value="Disabled search" placeholder="Search..." description="This search field is disabled" style="width:280px" />
        <x-search-field name="dis-empty" label="Search" disabled placeholder="Search..." description="This search field is disabled" style="width:280px" />
    </div>
<pre class="cd-code"><code>&lt;x-search-field name="search" label="Search" disabled value="Disabled search"
    placeholder="Search..." description="This search field is disabled" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Validation</h2>
    <div class="cd-example__stage" style="flex-direction:column;align-items:flex-start;gap:16px">
        <x-search-field name="inv-search" label="Search" required invalid value="ab" placeholder="Search..." style="width:280px" />
        <x-search-field name="inv-search2" label="Search" invalid value="invalid@query" placeholder="Search..." style="width:280px" />
    </div>
<pre class="cd-code"><code>&lt;x-search-field name="search" label="Search" required invalid value="ab"
    placeholder="Search..." /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Full Width</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:400px;max-width:100%">
            <x-search-field name="fw-search" label="Search" placeholder="Search..." style="width:100%" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;div style="width:400px"&gt;
    &lt;x-search-field name="search" label="Search" placeholder="Search..." style="width:100%" /&gt;
&lt;/div&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">On Surface</h2>
    <div class="cd-example__stage" style="display:block">
        <x-surface variant="secondary" style="display:flex;flex-direction:column;gap:16px;max-width:24rem;border-radius:1.5rem;padding:1.5rem">
            <x-search-field name="surf-search" label="Search" placeholder="Search..." description="Enter keywords to search" style="width:100%" />
            <x-search-field name="surf-search2" label="Advanced search" placeholder="Advanced search..." description="Use filters to refine your search" style="width:100%" />
        </x-surface>
    </div>
<pre class="cd-code"><code>&lt;x-surface variant="secondary"&gt;
    &lt;x-search-field name="search" label="Search" placeholder="Search..."
        description="Enter keywords to search" /&gt;
&lt;/x-surface&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Keyboard Shortcut</h2>
    <div class="cd-example__stage" style="flex-direction:column;align-items:flex-start;gap:16px">
        <x-search-field name="kbd-search" label="Search" placeholder="Search..." description="Use a keyboard shortcut to quickly focus this field" style="width:280px" />
        <div style="display:flex;align-items:center;gap:8px;font-size:14px">
            <span>Press</span>
            <x-kbd abbr="Shift">S</x-kbd>
            <span>to focus the search field</span>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-search-field name="search" label="Search" placeholder="Search..." /&gt;
&lt;x-kbd abbr="Shift"&gt;S&lt;/x-kbd&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>''</code></td><td>Form field name (also default id)</td></tr>
            <tr><td><code>value</code></td><td><code>string</code></td><td><code>''</code></td><td>Initial input value</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td>—</td><td>Field label shown above the input</td></tr>
            <tr><td><code>description</code></td><td><code>string</code></td><td>—</td><td>Helper text shown below the input</td></tr>
            <tr><td><code>required</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Marks the field as required</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Disables the input and clear button</td></tr>
            <tr><td><code>invalid</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Applies the invalid/error visual state</td></tr>
            <tr><td colspan="4"><em>Extra attributes (placeholder, class, style, id) are forwarded to the underlying &lt;input&gt;.</em></td></tr>
        </tbody>
    </table>
</div>
