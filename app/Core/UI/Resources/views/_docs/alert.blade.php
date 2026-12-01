<p class="cd__lead">Display important messages and notifications to users with status indicators.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage" style="display:block">
        <x-alert title="New features available">
            Check out our latest updates including dark mode support and improved accessibility features.
        </x-alert>
    </div>
<pre class="cd-code"><code>&lt;x-alert title="New features available"&gt;
    Check out our latest updates including dark mode support and improved accessibility features.
&lt;/x-alert&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Status</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:16px;width:100%;max-width:576px">
            <x-alert type="default" title="General information" :with-close="false">Something you might want to know.</x-alert>
            <x-alert type="accent" title="Update available" :with-close="false">A new version of the application is available.</x-alert>
            <x-alert type="success" title="Profile updated successfully" :with-close="false">Your changes have been saved.</x-alert>
            <x-alert type="warning" title="Scheduled maintenance" :with-close="false">Our services will be unavailable on Sunday.</x-alert>
            <x-alert type="danger" title="Unable to connect to server" :with-close="false">We're experiencing connection issues.</x-alert>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-alert type="default" title="General information"&gt;...&lt;/x-alert&gt;
&lt;x-alert type="accent" title="Update available"&gt;...&lt;/x-alert&gt;
&lt;x-alert type="success" title="Profile updated successfully"&gt;...&lt;/x-alert&gt;
&lt;x-alert type="warning" title="Scheduled maintenance"&gt;...&lt;/x-alert&gt;
&lt;x-alert type="danger" title="Unable to connect to server"&gt;...&lt;/x-alert&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With action</h2>
    <div class="cd-example__stage" style="display:block">
        <x-alert type="accent" title="Update available" :with-close="false">
            A new version of the application is available. Please refresh to get the latest features and bug fixes.
            <div style="margin-top:12px">
                <x-button size="sm"><x-icon path="sl.linear.restart" /> Refresh</x-button>
            </div>
        </x-alert>
        <div style="height:16px"></div>
        <x-alert type="danger" title="Unable to connect to server" :with-close="false">
            We're experiencing connection issues. Please try the following:
            <ul style="margin-top:8px;padding-left:18px;list-style:disc;display:flex;flex-direction:column;gap:4px;font-size:13px">
                <li>Check your internet connection</li>
                <li>Refresh the page</li>
                <li>Clear your browser cache</li>
            </ul>
            <div style="margin-top:12px">
                <x-button size="sm" type="danger"><x-icon path="sl.linear.restart" /> Retry</x-button>
            </div>
        </x-alert>
    </div>
<pre class="cd-code"><code>&lt;x-alert type="accent" title="Update available"&gt;
    A new version of the application is available.
    &lt;x-button size="sm"&gt;&lt;x-icon path="sl.linear.restart" /&gt; Refresh&lt;/x-button&gt;
&lt;/x-alert&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Without description</h2>
    <div class="cd-example__stage" style="display:block">
        <x-alert type="success" title="Profile updated successfully" />
    </div>
<pre class="cd-code"><code>&lt;x-alert type="success" title="Profile updated successfully" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Dismissible</h2>
    <div class="cd-example__stage" style="display:block">
        <x-alert type="success" title="Profile updated successfully" with-close>
            Your changes have been saved. Click the close button to dismiss this alert.
        </x-alert>
    </div>
<pre class="cd-code"><code>&lt;x-alert type="success" title="Profile updated successfully" with-close&gt;
    Your changes have been saved.
&lt;/x-alert&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Custom indicator</h2>
    <div class="cd-example__stage" style="display:block">
        <x-alert type="accent" icon="tb.outline.loader-2" title="Processing your request" :with-close="false">
            Please wait while we sync your data. This may take a few moments.
        </x-alert>
    </div>
<pre class="cd-code"><code>&lt;x-alert type="accent" icon="tb.outline.loader-2" title="Processing your request"&gt;
    Please wait while we sync your data.
&lt;/x-alert&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Outlined</h2>
    <div class="cd-example__stage" style="display:block">
        <x-alert type="accent" title="Bordered surface" only-borders :with-close="false">
            Uses a transparent surface with a semantic status border instead of the tinted fill.
        </x-alert>
    </div>
<pre class="cd-code"><code>&lt;x-alert type="accent" title="Bordered surface" only-borders&gt;
    Uses a transparent surface with a semantic status border.
&lt;/x-alert&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>type</code></td><td><code>default | info | accent | primary | success | warning | error | danger</code></td><td><code>info</code></td><td>Status variant driving colour and default icon</td></tr>
            <tr><td><code>title</code></td><td><code>string</code></td><td>—</td><td>Bold title line above the description</td></tr>
            <tr><td><code>icon</code></td><td><code>string</code></td><td>—</td><td>Override the indicator icon (defaults per status)</td></tr>
            <tr><td><code>withClose</code></td><td><code>boolean</code></td><td><code>true</code></td><td>Show the dismiss close button</td></tr>
            <tr><td><code>onlyBorders</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Transparent surface with a status border</td></tr>
            <tr><td><code>slot</code></td><td><code>content</code></td><td>—</td><td>Description body of the alert</td></tr>
        </tbody>
    </table>
</div>
