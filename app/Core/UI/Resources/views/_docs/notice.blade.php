<p class="cd__lead">A persistent, anchored notification card: cookie consent, permission prompts, subscription offers — anything that must wait for a decision instead of fading out like a toast. Notices are teleported into a fixed <code>&lt;x-notice-region&gt;</code> by the kit runtime, remember their dismissal (cookie or localStorage) and stack when several share a placement — cookie consent and a push prompt land in the same corner without extra wiring. The card is a 328px column: optional icon + title head row, muted description, right-aligned compact actions, and a floating close button.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:328px">
            <x-notice inline title="We use cookies" icon="tb.outline.cookie" :dismissible="false">
                Cookies keep the site running smoothly.
                <x-slot:actions>
                    <x-link href="#">Learn more</x-link>
                    <x-button type="primary" size="small">Got it</x-button>
                </x-slot:actions>
            </x-notice>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-notice name="accept-cookie" persist="cookie" :expires="365"
          placement="bottom-end" icon="tb.outline.cookie"
          title="We use cookies" :dismissible="false"&gt;
    Cookies keep the site running smoothly.
    &lt;x-slot:actions&gt;
        &lt;x-link href="/privacy"&gt;Learn more&lt;/x-link&gt;
        &lt;x-button type="primary" size="small" data-notice-dismiss&gt;Got it&lt;/x-button&gt;
    &lt;/x-slot:actions&gt;
&lt;/x-notice&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Variants</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:328px;display:flex;flex-direction:column;gap:12px">
            <x-notice inline title="Cookies" icon="tb.outline.cookie">We use cookies to keep the site running.</x-notice>
            <x-notice inline variant="accent" title="Push notifications">Get instant updates about important events.</x-notice>
            <x-notice inline variant="success" title="Subscribed">You will receive updates from now on.</x-notice>
            <x-notice inline variant="warning" title="Storage almost full">Free up space to keep uploading.</x-notice>
            <x-notice inline variant="danger" title="Payment failed">Update your billing details.</x-notice>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-notice variant="accent" title="Push notifications"&gt;
    Get instant updates about important events.
&lt;/x-notice&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Actions & events</h2>
    <p class="cd__lead" style="margin-bottom:12px">Any element with <code>data-notice-dismiss</code> closes the notice and records the dismissal. <code>data-notice-action="value"</code> fires a bubbling <code>notice:action</code> event so module code can react without owning the markup; closing always fires <code>notice:dismiss</code>.</p>
    <div class="cd-example__stage" style="display:block">
        <div style="width:328px">
            <x-notice inline variant="accent" title="Stay in the loop">
                Enable browser notifications to hear about new events.
                <x-slot:actions>
                    <x-button type="ghost" size="small">Not now</x-button>
                    <x-button type="primary" size="small">Enable</x-button>
                </x-slot:actions>
            </x-notice>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-notice name="push-permission" persist="local" :expires="14" placement="bottom-start"&gt;
    Enable browser notifications to hear about new events.
    &lt;x-slot:actions&gt;
        &lt;x-button type="ghost" size="small" data-notice-dismiss&gt;Not now&lt;/x-button&gt;
        &lt;x-button type="primary" size="small" data-notice-action="enable"&gt;Enable&lt;/x-button&gt;
    &lt;/x-slot:actions&gt;
&lt;/x-notice&gt;

document.addEventListener('notice:action', function (event) {
    if (event.detail.name === 'push-permission' &amp;&amp; event.detail.action === 'enable') {
        requestPermission(event.detail.notice);
    }
});</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">JavaScript API</h2>
<pre class="cd-code"><code>NoticeKit.show({
    variant: 'accent',
    placement: 'bottom-end',
    title: 'Update available',
    description: 'Reload to get the latest version.',
    name: 'update-1-2-0',
    persist: 'local',
    expires: 30,
    actions: [{ label: 'Reload', variant: 'primary', callback: () =&gt; location.reload() }],
});

NoticeKit.dismiss(element, { persist: false });
NoticeKit.isDismissed('accept-cookie', 'cookie');
NoticeKit.forget('accept-cookie', 'cookie');</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference — <code>&lt;x-notice&gt;</code></h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>variant</code> / <code>type</code></td><td><code>default | accent | success | warning | danger</code></td><td><code>default</code></td><td>Visual/semantic style. <code>error</code> is an alias of <code>danger</code>.</td></tr>
            <tr><td><code>placement</code></td><td><code>top | top-start | top-end | bottom | bottom-start | bottom-end</code></td><td><code>bottom-end</code></td><td>Corner the runtime pins the notice to.</td></tr>
            <tr><td><code>name</code></td><td><code>string</code></td><td>—</td><td>Persistence key. Also deduplicates: a second notice with the same name never mounts.</td></tr>
            <tr><td><code>persist</code></td><td><code>cookie | local | none</code></td><td><code>cookie</code></td><td>Where the dismissal is remembered. <code>cookie</code> lets PHP skip rendering next time.</td></tr>
            <tr><td><code>expires</code></td><td><code>int</code> (days)</td><td><code>365</code></td><td>How long the dismissal holds.</td></tr>
            <tr><td><code>title</code></td><td><code>string</code></td><td>—</td><td>Bold heading line.</td></tr>
            <tr><td><code>description</code> / <code>message</code></td><td><code>string</code></td><td>—</td><td>Body text. Falls back to the default slot.</td></tr>
            <tr><td><code>icon</code></td><td><code>string</code></td><td>variant icon</td><td>Icon path rendered in <code>.notice__head</code>. Pass <code>false</code>-ish to omit.</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td><code>title</code></td><td>Accessible name for the region landmark.</td></tr>
            <tr><td><code>dismissible</code></td><td><code>boolean</code></td><td><code>true</code></td><td>Show the close button.</td></tr>
            <tr><td><code>inline</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Render in place instead of teleporting into the fixed region.</td></tr>
            <tr><td><code>actions</code> <em>(slot)</em></td><td><code>slot</code></td><td>—</td><td>Buttons / links row.</td></tr>
            <tr><td><code>indicator</code> <em>(slot)</em></td><td><code>slot</code></td><td>—</td><td>Custom leading element in the head row, replaces <code>icon</code>.</td></tr>
            <tr><td><code>close</code> <em>(slot)</em></td><td><code>slot</code></td><td>—</td><td>Custom close-button content.</td></tr>
        </tbody>
    </table>
    <h2 class="cd-example__title" style="margin-top:24px">API Reference — <code>&lt;x-notice-region&gt;</code></h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>placement</code></td><td><code>top | top-start | top-end | bottom | bottom-start | bottom-end</code></td><td><code>bottom-end</code></td><td>Fixed corner the stack is pinned to. Created on demand by the runtime when absent.</td></tr>
            <tr><td><code>live</code></td><td><code>polite | assertive</code></td><td><code>polite</code></td><td><code>aria-live</code> politeness for the region.</td></tr>
        </tbody>
    </table>
</div>
