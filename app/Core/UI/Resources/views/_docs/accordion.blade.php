<p class="cd__lead">A vertically stacked set of interactive headings that each reveal a section of content.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage" style="display:block">
        <x-accordion style="width:100%;max-width:28rem">
            <x-accordion.item heading="How do I place an order?">Browse our products, add items to your cart, and proceed to checkout. You'll need to provide shipping and payment information to complete your purchase.</x-accordion.item>
            <x-accordion.item heading="Can I modify or cancel my order?">Yes, you can modify or cancel your order before it's shipped. Once your order is processed, you can't make changes.</x-accordion.item>
            <x-accordion.item heading="What payment methods do you accept?">We accept all major credit cards, including Visa, Mastercard, and American Express.</x-accordion.item>
            <x-accordion.item heading="How much does shipping cost?">Shipping costs vary based on your location and the size of your order. We offer free shipping for orders over $50.</x-accordion.item>
            <x-accordion.item heading="Do you ship internationally?">Yes, we ship to most countries. Please check our shipping rates and policies for more information.</x-accordion.item>
        </x-accordion>
    </div>
<pre class="cd-code"><code>&lt;x-accordion&gt;
    &lt;x-accordion.item heading="How do I place an order?"&gt;Browse our products…&lt;/x-accordion.item&gt;
    &lt;x-accordion.item heading="Can I modify or cancel my order?"&gt;Yes, you can modify…&lt;/x-accordion.item&gt;
    &lt;x-accordion.item heading="What payment methods do you accept?"&gt;We accept all major cards…&lt;/x-accordion.item&gt;
&lt;/x-accordion&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Default Open</h2>
    <div class="cd-example__stage" style="display:block">
        <x-accordion style="width:100%;max-width:28rem">
            <x-accordion.item heading="Getting Started" open>Learn the basics and how to integrate it into your project. This section covers installation, setup, and your first component.</x-accordion.item>
            <x-accordion.item heading="Core Concepts">Understand the fundamental concepts behind the kit, including the component pattern and accessibility features.</x-accordion.item>
            <x-accordion.item heading="Advanced Usage">Explore advanced features like custom variants and theme customization.</x-accordion.item>
        </x-accordion>
    </div>
<pre class="cd-code"><code>&lt;x-accordion&gt;
    &lt;x-accordion.item heading="Getting Started" open&gt;Learn the basics…&lt;/x-accordion.item&gt;
    &lt;x-accordion.item heading="Core Concepts"&gt;Understand the fundamentals…&lt;/x-accordion.item&gt;
&lt;/x-accordion&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Surface</h2>
    <div class="cd-example__stage" style="display:block">
        <x-accordion class="accordion--surface" style="width:100%;max-width:28rem">
            <x-accordion.item heading="How do I place an order?">Browse our products, add items to your cart, and proceed to checkout. You'll need to provide shipping and payment information to complete your purchase.</x-accordion.item>
            <x-accordion.item heading="Can I modify or cancel my order?">Yes, you can modify or cancel your order before it's shipped. Once your order is processed, you can't make changes.</x-accordion.item>
            <x-accordion.item heading="What payment methods do you accept?">We accept all major credit cards, including Visa, Mastercard, and American Express.</x-accordion.item>
            <x-accordion.item heading="Do you ship internationally?">Yes, we ship to most countries. Please check our shipping rates and policies for more information.</x-accordion.item>
        </x-accordion>
    </div>
<pre class="cd-code"><code>&lt;x-accordion class="accordion--surface"&gt;
    &lt;x-accordion.item heading="How do I place an order?"&gt;Browse our products…&lt;/x-accordion.item&gt;
    &lt;x-accordion.item heading="Can I modify or cancel my order?"&gt;Yes, you can modify…&lt;/x-accordion.item&gt;
&lt;/x-accordion&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Multiple Expanded</h2>
    <div class="cd-example__stage" style="display:block">
        <x-accordion multiple style="width:100%;max-width:28rem">
            <x-accordion.item heading="Getting Started">Learn the basics and how to integrate it into your project. This section covers installation, setup, and your first component.</x-accordion.item>
            <x-accordion.item heading="Core Concepts">Understand the fundamental concepts, including the component pattern and accessibility features.</x-accordion.item>
            <x-accordion.item heading="Advanced Usage">Explore advanced features like custom variants, theme customization, and integration with other libraries.</x-accordion.item>
            <x-accordion.item heading="Best Practices">Follow our recommended best practices for building performant, accessible, and maintainable applications.</x-accordion.item>
        </x-accordion>
    </div>
<pre class="cd-code"><code>&lt;x-accordion multiple&gt;
    &lt;x-accordion.item heading="Getting Started"&gt;Learn the basics…&lt;/x-accordion.item&gt;
    &lt;x-accordion.item heading="Core Concepts"&gt;Understand the fundamentals…&lt;/x-accordion.item&gt;
&lt;/x-accordion&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Without Separator</h2>
    <div class="cd-example__stage" style="display:block">
        <x-accordion style="width:100%;max-width:28rem">
            <x-accordion.item heading="How do I place an order?" data-hide-separator="true">Browse our products, add items to your cart, and proceed to checkout. You'll need to provide shipping and payment information to complete your purchase.</x-accordion.item>
            <x-accordion.item heading="Can I modify or cancel my order?" data-hide-separator="true">Yes, you can modify or cancel your order before it's shipped. Once your order is processed, you can't make changes.</x-accordion.item>
            <x-accordion.item heading="What payment methods do you accept?" data-hide-separator="true">We accept all major credit cards, including Visa, Mastercard, and American Express.</x-accordion.item>
        </x-accordion>
    </div>
<pre class="cd-code"><code>&lt;x-accordion&gt;
    &lt;x-accordion.item heading="How do I place an order?" data-hide-separator="true"&gt;Browse…&lt;/x-accordion.item&gt;
    &lt;x-accordion.item heading="Can I modify or cancel my order?" data-hide-separator="true"&gt;Yes…&lt;/x-accordion.item&gt;
&lt;/x-accordion&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Items via array</h2>
    <div class="cd-example__stage" style="display:block">
        <x-accordion :items="[
            ['heading' => 'General', 'content' => 'Everything you need to know about getting up and running.', 'open' => true],
            ['heading' => 'Licensing', 'content' => 'A standard license is for personal use; a pro license includes commercial rights.'],
            ['heading' => 'Support', 'content' => 'Reach our support team through the contact form on our website.'],
        ]" style="width:100%;max-width:28rem" />
    </div>
<pre class="cd-code"><code>&lt;x-accordion :items="[
    ['heading' =&gt; 'General', 'content' =&gt; 'Everything you need…', 'open' =&gt; true],
    ['heading' =&gt; 'Licensing', 'content' =&gt; 'A standard license is…'],
    ['heading' =&gt; 'Support', 'content' =&gt; 'Reach our support team…'],
]" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">FAQ Layout</h2>
    <div class="cd-example__stage" style="display:block;width:100%">
        <div style="display:flex;flex-direction:column;gap:1.5rem;width:100%;max-width:36rem">
            <div>
                <h3 style="font-size:1.5rem;font-weight:700;margin:0">Frequently Asked Questions</h3>
                <p style="color:var(--muted);font-weight:500;margin:.25rem 0 0">Everything you need to know about licensing and usage.</p>
            </div>
            <div>
                <p style="color:var(--muted);font-weight:500;margin:0 0 .5rem">General</p>
                <x-accordion class="accordion--surface" style="width:100%">
                    <x-accordion.item heading="How do I place an order?">Browse our products, add items to your cart, and proceed to checkout.</x-accordion.item>
                    <x-accordion.item heading="Can I modify or cancel my order?">Yes, you can modify or cancel your order before it's shipped.</x-accordion.item>
                </x-accordion>
            </div>
            <div>
                <p style="color:var(--muted);font-weight:500;margin:0 0 .5rem">Licensing</p>
                <x-accordion class="accordion--surface" style="width:100%">
                    <x-accordion.item heading="How do I purchase a license?">Purchase a license directly from our website. Select the license type that fits your needs.</x-accordion.item>
                    <x-accordion.item heading="What is the difference between a standard and a pro license?">A standard license is for personal use; a pro license includes commercial use rights and priority support.</x-accordion.item>
                </x-accordion>
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;p&gt;General&lt;/p&gt;
&lt;x-accordion class="accordion--surface"&gt;
    &lt;x-accordion.item heading="How do I place an order?"&gt;Browse our products…&lt;/x-accordion.item&gt;
    &lt;x-accordion.item heading="Can I modify or cancel my order?"&gt;Yes, you can modify…&lt;/x-accordion.item&gt;
&lt;/x-accordion&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <h3 class="cd-example__title" style="font-size:1rem">Accordion</h3>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>items</code></td><td><code>array|null</code></td><td><code>null</code></td><td>Array of <code>['heading' =&gt; , 'content' =&gt; , 'open' =&gt; ]</code>; when omitted, use nested <code>&lt;x-accordion.item&gt;</code> in the slot</td></tr>
            <tr><td><code>multiple</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Allow several items to stay expanded at once (otherwise opening one closes the others)</td></tr>
            <tr><td><code>class="accordion--surface"</code></td><td><code>string</code></td><td>—</td><td>Surface variant with a bordered, rounded container</td></tr>
        </tbody>
    </table>
    <h3 class="cd-example__title" style="font-size:1rem">Accordion.Item</h3>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>heading</code></td><td><code>string</code></td><td><code>''</code></td><td>Trigger label text</td></tr>
            <tr><td><code>open</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the item is expanded by default</td></tr>
            <tr><td><code>data-hide-separator</code></td><td><code>"true"</code></td><td>—</td><td>Hide the bottom divider under the item</td></tr>
        </tbody>
    </table>
</div>
