<p class="cd__lead">The Flute AI bot. A canvas drawing that breathes, blinks and turns towards the pointer; the state sets its face and motion. It brings its own scripts once per page; until they load the <code>flute.ai</code> glyph stands in.</p>

<section class="cd-example">
    <h2 class="cd-example__title">States</h2>
    <p class="cd-example__desc">happy hops once, alert shakes once. Change <code>data-state</code> on the element and the bot changes without a reload.</p>
    <div class="cd-example__stage" data-demo="states" style="gap:28px">
        <figure style="display:flex;flex-direction:column;align-items:center;gap:8px;margin:0"><x-bot-avatar state="default" :size="96" /><figcaption style="font-size:13px;color:var(--text-400)">Idle</figcaption></figure>
        <figure style="display:flex;flex-direction:column;align-items:center;gap:8px;margin:0"><x-bot-avatar state="thinking" :size="96" /><figcaption style="font-size:13px;color:var(--text-400)">Thinking (alias of working)</figcaption></figure>
        <figure style="display:flex;flex-direction:column;align-items:center;gap:8px;margin:0"><x-bot-avatar state="happy" :size="96" /><figcaption style="font-size:13px;color:var(--text-400)">Happy</figcaption></figure>
        <figure style="display:flex;flex-direction:column;align-items:center;gap:8px;margin:0"><x-bot-avatar state="alert" :size="96" /><figcaption style="font-size:13px;color:var(--text-400)">Alert</figcaption></figure>
        <figure style="display:flex;flex-direction:column;align-items:center;gap:8px;margin:0"><x-bot-avatar state="error" :size="96" /><figcaption style="font-size:13px;color:var(--text-400)">Error</figcaption></figure>
        <figure style="display:flex;flex-direction:column;align-items:center;gap:8px;margin:0"><x-bot-avatar state="sleeping" :size="96" /><figcaption style="font-size:13px;color:var(--text-400)">Sleeping</figcaption></figure>
    </div>
<pre class="cd-code"><code>&lt;x-bot-avatar state="happy" /&gt;
&lt;x-bot-avatar state="alert" :size="96" label="Flute AI found violations" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Sizes</h2>
    <div class="cd-example__stage">
        <x-bot-avatar :size="32" />
        <x-bot-avatar :size="64" />
        <x-bot-avatar :size="120" />
        <x-bot-avatar :size="160" />
    </div>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With a line</h2>
    <p class="cd-example__desc">The slot becomes a bubble next to the bot.</p>
    <div class="cd-example__stage" style="flex-direction:column;align-items:flex-start;gap:18px">
        <x-bot-avatar state="happy" :size="48">Nothing breaks the rules</x-bot-avatar>
        <x-bot-avatar state="alert" :size="48">3 posts break the rules</x-bot-avatar>
        <x-bot-avatar state="thinking" :size="48">Checking new posts</x-bot-avatar>
        <x-bot-avatar state="error" :size="48">The check didn't finish. Try again later</x-bot-avatar>
        <x-bot-avatar state="sleeping" :size="48">Nothing checked yet</x-bot-avatar>
    </div>
<pre class="cd-code"><code>&lt;x-bot-avatar state="happy" :size="48"&gt;Nothing breaks the rules&lt;/x-bot-avatar&gt;</code></pre>
</section>
