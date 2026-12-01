<p class="cd__lead">A transient notification surface. Renders a message with an optional indicator, title, description, action and close button. Stack several inside an <code>&lt;x-toast-region&gt;</code> to pin them to a screen corner.</p>

{{-- Docs-only: runtime toast is position:absolute; static previews flow normally. --}}
<style>.cd-toast-demo .toast{position:relative;}.cd-toast-demo{max-width:100%}</style>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage" style="display:block">
        <div class="cd-toast-demo" style="width:380px">
            <x-toast frontmost="true" title="You have been invited to join a team"
                     description="Bob sent you an invitation to join the team"
                     action="Dismiss">
                <x-slot:indicator><x-icon path="sl.linear.users-group-rounded" /></x-slot:indicator>
            </x-toast>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-toast title="You have been invited to join a team"
         description="Bob sent you an invitation to join the team"
         action="Dismiss"&gt;
    &lt;x-slot:indicator&gt;&lt;x-icon path="sl.linear.users-group-rounded" /&gt;&lt;/x-slot:indicator&gt;
&lt;/x-toast&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Variants</h2>
    <div class="cd-example__stage" style="display:block">
        <div class="cd-toast-demo" style="width:380px;display:flex;flex-direction:column;gap:12px">
            <x-toast frontmost="true">Simple message</x-toast>
            <x-toast frontmost="true" variant="success">Operation completed</x-toast>
            <x-toast frontmost="true" variant="accent">New update available</x-toast>
            <x-toast frontmost="true" variant="warning">Please check your settings</x-toast>
            <x-toast frontmost="true" variant="danger">Something went wrong</x-toast>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-toast&gt;Simple message&lt;/x-toast&gt;
&lt;x-toast variant="success"&gt;Operation completed&lt;/x-toast&gt;
&lt;x-toast variant="accent"&gt;New update available&lt;/x-toast&gt;
&lt;x-toast variant="warning"&gt;Please check your settings&lt;/x-toast&gt;
&lt;x-toast variant="danger"&gt;Something went wrong&lt;/x-toast&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Title & Description</h2>
    <div class="cd-example__stage" style="display:block">
        <div class="cd-toast-demo" style="width:380px;display:flex;flex-direction:column;gap:12px">
            <x-toast frontmost="true" variant="accent"
                     title="You have 2 credits left"
                     description="Get a paid plan for more credits"
                     action="Upgrade" />
            <x-toast frontmost="true" variant="success"
                     title="You have upgraded your plan"
                     description="You can continue using the chat"
                     action="Billing" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-toast variant="accent"
         title="You have 2 credits left"
         description="Get a paid plan for more credits"
         action="Upgrade" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Indicator</h2>
    <div class="cd-example__stage" style="display:block">
        <div class="cd-toast-demo" style="width:380px;display:flex;flex-direction:column;gap:12px">
            <x-toast frontmost="true" description="Custom icon indicator">
                <x-slot:indicator><x-icon path="sl.linear.star" /></x-slot:indicator>
            </x-toast>
            <x-toast frontmost="true" variant="danger"
                     title="Storage is full"
                     description="Remove files to release space."
                     action="Remove">
                <x-slot:indicator><x-icon path="sl.linear.ssd-square" /></x-slot:indicator>
            </x-toast>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-toast description="Custom icon indicator"&gt;
    &lt;x-slot:indicator&gt;&lt;x-icon path="sl.linear.star" /&gt;&lt;/x-slot:indicator&gt;
&lt;/x-toast&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Action</h2>
    <div class="cd-example__stage" style="display:block">
        <div class="cd-toast-demo" style="width:380px;display:flex;flex-direction:column;gap:12px">
            <x-toast frontmost="true" title="Event created"
                     description="Event has been created"
                     action="Undo" />
            <x-toast frontmost="true" variant="warning"
                     title="You have no credits left"
                     description="Upgrade to a paid plan to continue">
                <x-slot:action><x-button size="sm" type="secondary">Upgrade</x-button></x-slot:action>
            </x-toast>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-toast title="Event created" description="Event has been created" action="Undo" /&gt;

&lt;x-toast variant="warning" title="You have no credits left"
         description="Upgrade to a paid plan to continue"&gt;
    &lt;x-slot:action&gt;&lt;x-button size="sm" type="secondary"&gt;Upgrade&lt;/x-button&gt;&lt;/x-slot:action&gt;
&lt;/x-toast&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Not Dismissible</h2>
    <div class="cd-example__stage" style="display:block">
        <div class="cd-toast-demo" style="width:380px">
            <x-toast frontmost="true" variant="accent" title="Persistent notice"
                     description="This toast has no close button" :dismissible="false" />
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-toast variant="accent" title="Persistent notice"
         description="This toast has no close button" :dismissible="false" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Placements</h2>
    <p class="cd__lead" style="margin-bottom:12px">Wrap toasts in an <code>&lt;x-toast-region&gt;</code> to pin them to a screen corner. The region is <code>position: fixed</code>, so this example shows the markup rather than a live floating stack. Valid placements: <code>top</code>, <code>top-start</code>, <code>top-end</code>, <code>bottom</code>, <code>bottom-start</code>, <code>bottom-end</code>.</p>
<pre class="cd-code"><code>&lt;x-toast-region placement="bottom-end"&gt;
    &lt;x-toast variant="success" title="Event created" description="Event has been created" /&gt;
&lt;/x-toast-region&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference — <code>&lt;x-toast&gt;</code></h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>variant</code> / <code>type</code></td><td><code>default | accent | success | warning | danger</code></td><td><code>default</code></td><td>Visual/semantic style. <code>error</code> is an alias of <code>danger</code>.</td></tr>
            <tr><td><code>placement</code></td><td><code>top | top-start | top-end | bottom | bottom-start | bottom-end</code></td><td><code>top</code></td><td>Placement styling applied to the toast.</td></tr>
            <tr><td><code>title</code></td><td><code>string</code></td><td>—</td><td>Bold heading line.</td></tr>
            <tr><td><code>description</code> / <code>message</code></td><td><code>string</code></td><td>—</td><td>Body text. Falls back to the default slot.</td></tr>
            <tr><td><code>action</code></td><td><code>string | slot</code></td><td>—</td><td>String renders a button; an element is placed as-is. Use the <code>action</code> slot for custom markup.</td></tr>
            <tr><td><code>dismissible</code></td><td><code>boolean</code></td><td><code>true</code></td><td>Show the close button.</td></tr>
            <tr><td><code>indicator</code> <em>(slot)</em></td><td><code>slot</code></td><td>—</td><td>Leading icon/element.</td></tr>
            <tr><td><code>close</code> <em>(slot)</em></td><td><code>slot</code></td><td>—</td><td>Custom close-button content.</td></tr>
            <tr><td><code>frontmost</code> / <code>hidden</code></td><td><code>boolean</code></td><td>—</td><td>Stacking state data-attributes for the region runtime.</td></tr>
        </tbody>
    </table>
    <h2 class="cd-example__title" style="margin-top:24px">API Reference — <code>&lt;x-toast-region&gt;</code></h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>placement</code></td><td><code>top | top-start | top-end | bottom | bottom-start | bottom-end</code></td><td><code>top</code></td><td>Fixed corner the stack is pinned to.</td></tr>
            <tr><td><code>live</code></td><td><code>polite | assertive</code></td><td><code>polite</code></td><td><code>aria-live</code> politeness for the region.</td></tr>
        </tbody>
    </table>
</div>
