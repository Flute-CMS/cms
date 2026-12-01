<p class="cd__lead">Navigation breadcrumbs showing the current page's location within a hierarchy.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage">
        <x-breadcrumbs :items="[
            ['title' => 'Home', 'url' => '#'],
            ['title' => 'Products', 'url' => '#'],
            ['title' => 'Electronics', 'url' => '#'],
            ['title' => 'Laptop'],
        ]" />
    </div>
<pre class="cd-code"><code>&lt;x-breadcrumbs :items="[
    ['title' =&gt; 'Home', 'url' =&gt; '#'],
    ['title' =&gt; 'Products', 'url' =&gt; '#'],
    ['title' =&gt; 'Electronics', 'url' =&gt; '#'],
    ['title' =&gt; 'Laptop'],
]" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Navigation Levels — Two Items</h2>
    <div class="cd-example__stage">
        <x-breadcrumbs :items="[
            ['title' => 'Home', 'url' => '#'],
            ['title' => 'Current Page'],
        ]" />
    </div>
<pre class="cd-code"><code>&lt;x-breadcrumbs :items="[
    ['title' =&gt; 'Home', 'url' =&gt; '#'],
    ['title' =&gt; 'Current Page'],
]" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Navigation Levels — Three Items</h2>
    <div class="cd-example__stage">
        <x-breadcrumbs :items="[
            ['title' => 'Home', 'url' => '#'],
            ['title' => 'Category', 'url' => '#'],
            ['title' => 'Current Page'],
        ]" />
    </div>
<pre class="cd-code"><code>&lt;x-breadcrumbs :items="[
    ['title' =&gt; 'Home', 'url' =&gt; '#'],
    ['title' =&gt; 'Category', 'url' =&gt; '#'],
    ['title' =&gt; 'Current Page'],
]" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Custom Separator</h2>
    <p class="cd-example__note">The reference exposes a <code>separator</code> prop per instance; our component uses a
        fixed caret separator, so this renders the default chevron. See the gaps note.</p>
    <div class="cd-example__stage">
        <x-breadcrumbs :items="[
            ['title' => 'Home', 'url' => '#'],
            ['title' => 'Products', 'url' => '#'],
            ['title' => 'Electronics', 'url' => '#'],
            ['title' => 'Laptop'],
        ]" />
    </div>
<pre class="cd-code"><code>&lt;x-breadcrumbs :items="[
    ['title' =&gt; 'Home', 'url' =&gt; '#'],
    ['title' =&gt; 'Laptop'],
]" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled State</h2>
    <p class="cd-example__note">The reference has an <code>isDisabled</code> flag that dims the whole trail; our component
        has no disabled prop, so this shows the default enabled trail. See the gaps note.</p>
    <div class="cd-example__stage">
        <x-breadcrumbs :items="[
            ['title' => 'Home', 'url' => '#'],
            ['title' => 'Products', 'url' => '#'],
            ['title' => 'Electronics', 'url' => '#'],
            ['title' => 'Laptop'],
        ]" />
    </div>
<pre class="cd-code"><code>&lt;x-breadcrumbs :items="[
    ['title' =&gt; 'Home', 'url' =&gt; '#'],
    ['title' =&gt; 'Laptop'],
]" /&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>items</code></td><td><code>array</code></td><td><code>[]</code></td><td>Ordered trail; each entry is <code>['title' => string, 'url' => ?string]</code>. The last item renders as the current page; items without a <code>url</code> render as plain text.</td></tr>
        </tbody>
    </table>
</div>
