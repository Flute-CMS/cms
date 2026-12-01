@php $av = 'https://i.pravatar.cc/150?u='; @endphp
<p class="cd__lead">Displays a user image with an initials or colour fallback when no picture is available.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Basic</h2>
    <div class="cd-example__stage">
        <x-avatar src="{{ $av }}blue" alt="John Doe" fallback="JD" />
        <x-avatar src="{{ $av }}green" alt="Blue" fallback="B" />
        <x-avatar fallback="JR" />
    </div>
<pre class="cd-code"><code>&lt;x-avatar src="/avatars/blue.jpg" alt="John Doe" fallback="JD" /&gt;
&lt;x-avatar src="/avatars/green.jpg" alt="Blue" fallback="B" /&gt;
&lt;x-avatar fallback="JR" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Sizes</h2>
    <div class="cd-example__stage">
        <x-avatar size="sm" src="{{ $av }}blue" alt="Small" fallback="SM" />
        <x-avatar size="md" src="{{ $av }}purple" alt="Medium" fallback="MD" />
        <x-avatar size="lg" src="{{ $av }}red" alt="Large" fallback="LG" />
    </div>
<pre class="cd-code"><code>&lt;x-avatar size="sm" src="…" fallback="SM" /&gt;
&lt;x-avatar size="md" src="…" fallback="MD" /&gt;
&lt;x-avatar size="lg" src="…" fallback="LG" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Colors</h2>
    <div class="cd-example__stage">
        <x-avatar variant="default" fallback="DF" />
        <x-avatar variant="accent" fallback="AC" />
        <x-avatar variant="success" fallback="SC" />
        <x-avatar variant="warning" fallback="WR" />
        <x-avatar variant="danger" fallback="DG" />
    </div>
<pre class="cd-code"><code>&lt;x-avatar variant="default" fallback="DF" /&gt;
&lt;x-avatar variant="accent" fallback="AC" /&gt;
&lt;x-avatar variant="success" fallback="SC" /&gt;
&lt;x-avatar variant="warning" fallback="WR" /&gt;
&lt;x-avatar variant="danger" fallback="DG" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Variants</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:16px">
            <div style="display:flex;align-items:center;gap:12px">
                <span style="width:56px;font-size:13px;opacity:.6">solid</span>
                <x-avatar variant="accent" fallback="AG" />
                <x-avatar variant="default" fallback="AG" />
                <x-avatar variant="success" fallback="AG" />
                <x-avatar variant="warning" fallback="AG" />
                <x-avatar variant="danger" fallback="AG" />
            </div>
            <div style="display:flex;align-items:center;gap:12px">
                <span style="width:56px;font-size:13px;opacity:.6">soft</span>
                <x-avatar soft variant="accent" fallback="AG" />
                <x-avatar soft variant="default" fallback="AG" />
                <x-avatar soft variant="success" fallback="AG" />
                <x-avatar soft variant="warning" fallback="AG" />
                <x-avatar soft variant="danger" fallback="AG" />
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-avatar variant="accent" fallback="AG" /&gt;
&lt;x-avatar soft variant="accent" fallback="AG" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Fallback</h2>
    <div class="cd-example__stage">
        <x-avatar fallback="JD" />
        <x-avatar src="https://invalid-url-to-show-fallback.com/image.jpg" alt="Delayed" fallback="NA" />
        <x-avatar variant="accent" fallback="GB" />
    </div>
<pre class="cd-code"><code>&lt;x-avatar fallback="JD" /&gt;
&lt;x-avatar src="/broken.jpg" fallback="NA" /&gt;
&lt;x-avatar variant="accent" fallback="GB" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Avatar Group</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:24px">
            <div style="display:flex">
                <x-avatar src="{{ $av }}blue" alt="John Doe" fallback="JD" style="margin-left:0;box-shadow:0 0 0 2px var(--background,#fff)" />
                <x-avatar src="{{ $av }}green" alt="Kate Wilson" fallback="KW" style="margin-left:-8px;box-shadow:0 0 0 2px var(--background,#fff)" />
                <x-avatar src="{{ $av }}purple" alt="Emily Chen" fallback="EC" style="margin-left:-8px;box-shadow:0 0 0 2px var(--background,#fff)" />
                <x-avatar src="{{ $av }}orange" alt="Michael Brown" fallback="MB" style="margin-left:-8px;box-shadow:0 0 0 2px var(--background,#fff)" />
            </div>
            <div style="display:flex">
                <x-avatar src="{{ $av }}blue" alt="John Doe" fallback="JD" style="margin-left:0;box-shadow:0 0 0 2px var(--background,#fff)" />
                <x-avatar src="{{ $av }}green" alt="Kate Wilson" fallback="KW" style="margin-left:-8px;box-shadow:0 0 0 2px var(--background,#fff)" />
                <x-avatar src="{{ $av }}purple" alt="Emily Chen" fallback="EC" style="margin-left:-8px;box-shadow:0 0 0 2px var(--background,#fff)" />
                <x-avatar fallback="+2" style="margin-left:-8px;box-shadow:0 0 0 2px var(--background,#fff)" />
            </div>
        </div>
    </div>
<pre class="cd-code"><code>&lt;div style="display:flex"&gt;
    &lt;x-avatar src="…/blue.jpg" fallback="JD" style="box-shadow:0 0 0 2px var(--background)" /&gt;
    &lt;x-avatar src="…/green.jpg" fallback="KW" style="margin-left:-8px;box-shadow:0 0 0 2px var(--background)" /&gt;
    &lt;x-avatar fallback="+2" style="margin-left:-8px" /&gt;
&lt;/div&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Custom Styles</h2>
    <div class="cd-example__stage">
        <x-avatar src="{{ $av }}blue" alt="Extra Large" fallback="XL" style="width:64px;height:64px;font-size:20px" />
        <x-avatar src="{{ $av }}purple" alt="Square" fallback="SQ" style="border-radius:12px" />
        <span style="position:relative;display:inline-flex">
            <x-avatar src="{{ $av }}orange" alt="Online" fallback="ON" />
            <span style="position:absolute;right:0;bottom:0;width:12px;height:12px;border-radius:50%;background:#22c55e;box-shadow:0 0 0 2px var(--background,#fff)"></span>
        </span>
    </div>
<pre class="cd-code"><code>&lt;x-avatar src="…" fallback="XL" style="width:64px;height:64px" /&gt;
&lt;x-avatar src="…" fallback="SQ" style="border-radius:12px" /&gt;
&lt;span style="position:relative;display:inline-flex"&gt;
    &lt;x-avatar src="…" fallback="ON" /&gt;
    &lt;span style="position:absolute;right:0;bottom:0;width:12px;height:12px;border-radius:50%;background:#22c55e"&gt;&lt;/span&gt;
&lt;/span&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>src</code></td><td><code>string</code></td><td>—</td><td>Image URL; when absent the fallback is shown</td></tr>
            <tr><td><code>alt</code></td><td><code>string</code></td><td><code>''</code></td><td>Alternative text for the image</td></tr>
            <tr><td><code>size</code></td><td><code>sm | md | lg</code></td><td><code>md</code></td><td>Size of the avatar</td></tr>
            <tr><td><code>variant</code></td><td><code>default | accent | success | warning | danger</code></td><td><code>default</code></td><td>Fallback colour</td></tr>
            <tr><td><code>soft</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Softer, tinted fallback style</td></tr>
            <tr><td><code>fallback</code></td><td><code>string</code></td><td>—</td><td>Initials/short text (also taken from the slot)</td></tr>
        </tbody>
    </table>
</div>
