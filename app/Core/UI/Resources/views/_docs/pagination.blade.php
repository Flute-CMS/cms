<p class="cd__lead">Navigation for splitting large collections across multiple pages. Renders the page window, ellipses and prev/next controls from a current page and total count.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage"><x-pagination page="1" totalPages="3" href="?page=:page" /></div>
<pre class="cd-code"><code>&lt;x-pagination page="1" totalPages="3" href="?page=:page" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Controlled</h2>
    <div class="cd-example__stage"><x-pagination page="6" totalPages="12" href="?page=:page" /></div>
<pre class="cd-code"><code>&lt;x-pagination page="6" totalPages="12" href="?page=:page" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Ellipsis</h2>
    <div class="cd-example__stage" style="flex-direction:column;gap:16px;align-items:stretch">
        <x-pagination page="1" totalPages="12" href="?page=:page" />
        <x-pagination page="7" totalPages="12" href="?page=:page" />
        <x-pagination page="12" totalPages="12" href="?page=:page" />
    </div>
<pre class="cd-code"><code>&lt;x-pagination page="1" totalPages="12" href="?page=:page" /&gt;
&lt;x-pagination page="7" totalPages="12" href="?page=:page" /&gt;
&lt;x-pagination page="12" totalPages="12" href="?page=:page" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Edge States</h2>
    <p class="cd__lead">On the first page the previous arrow is disabled; on the last page the next arrow is disabled — handled automatically.</p>
    <div class="cd-example__stage" style="flex-direction:column;gap:16px;align-items:stretch">
        <x-pagination page="1" totalPages="3" href="?page=:page" />
        <x-pagination page="3" totalPages="3" href="?page=:page" />
    </div>
<pre class="cd-code"><code>&lt;x-pagination page="1" totalPages="3" href="?page=:page" /&gt;
&lt;x-pagination page="3" totalPages="3" href="?page=:page" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Sizes</h2>
    <div class="cd-example__stage" style="flex-direction:column;gap:16px;align-items:stretch">
        <x-pagination page="1" totalPages="3" size="sm" href="?page=:page" />
        <x-pagination page="1" totalPages="3" size="md" href="?page=:page" />
        <x-pagination page="1" totalPages="3" size="lg" href="?page=:page" />
    </div>
<pre class="cd-code"><code>&lt;x-pagination page="1" totalPages="3" size="sm" href="?page=:page" /&gt;
&lt;x-pagination page="1" totalPages="3" size="md" href="?page=:page" /&gt;
&lt;x-pagination page="1" totalPages="3" size="lg" href="?page=:page" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Summary</h2>
    <div class="cd-example__stage" style="flex-direction:column;gap:16px;align-items:stretch">
        <x-pagination page="1" totalPages="12" href="?page=:page" summary="Showing 1-10 of 120 results" />
        <x-pagination page="1" totalPages="12" href="?page=:page" summary="true" />
    </div>
<pre class="cd-code"><code>&lt;x-pagination page="1" totalPages="12" href="?page=:page"
    summary="Showing 1-10 of 120 results" /&gt;

&lt;x-pagination page="1" totalPages="12" href="?page=:page" summary="true" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Custom Nav Labels</h2>
    <p class="cd__lead">Override the accessible labels of the previous/next arrows.</p>
    <div class="cd-example__stage"><x-pagination page="2" totalPages="3" href="?page=:page" previous-label="Back" next-label="Forward" /></div>
<pre class="cd-code"><code>&lt;x-pagination page="2" totalPages="3" href="?page=:page"
    previous-label="Back" next-label="Forward" /&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>page</code></td><td><code>int</code></td><td><code>1</code></td><td>Current active page (1-based)</td></tr>
            <tr><td><code>totalPages</code></td><td><code>int</code></td><td><code>1</code></td><td>Total number of pages. Nothing renders when ≤ 1</td></tr>
            <tr><td><code>href</code></td><td><code>string</code></td><td>—</td><td>Link template with a <code>:page</code> placeholder. Without it links render as non-clickable spans</td></tr>
            <tr><td><code>size</code></td><td><code>sm | md | lg</code></td><td>—</td><td>Size of the controls</td></tr>
            <tr><td><code>summary</code></td><td><code>string | true</code></td><td>—</td><td>Summary label; <code>true</code> renders <code>page / totalPages</code></td></tr>
            <tr><td><code>previousLabel</code></td><td><code>string</code></td><td>i18n prev</td><td>Accessible label for the previous arrow</td></tr>
            <tr><td><code>nextLabel</code></td><td><code>string</code></td><td>i18n next</td><td>Accessible label for the next arrow</td></tr>
        </tbody>
    </table>
</div>
