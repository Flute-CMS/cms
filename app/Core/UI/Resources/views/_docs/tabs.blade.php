<p class="cd__lead">An organized way to switch between related views, keeping context in one place.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage" style="display:block">
        <x-tabs name="docs-tabs-basic" :scrollable="false" style="width:100%;max-width:28rem">
            <x-slot:headings>
                <x-tab-heading name="dt-b-overview" active>Overview</x-tab-heading>
                <x-tab-heading name="dt-b-analytics">Analytics</x-tab-heading>
                <x-tab-heading name="dt-b-reports">Reports</x-tab-heading>
            </x-slot:headings>
            <x-tab-body>
                <x-tab-content name="dt-b-overview" active>View your project overview and recent activity.</x-tab-content>
                <x-tab-content name="dt-b-analytics">Track your metrics and analyze performance data.</x-tab-content>
                <x-tab-content name="dt-b-reports">Generate and download detailed reports.</x-tab-content>
            </x-tab-body>
        </x-tabs>
    </div>
<pre class="cd-code"><code>&lt;x-tabs name="basic"&gt;
    &lt;x-slot:headings&gt;
        &lt;x-tab-heading name="overview" active&gt;Overview&lt;/x-tab-heading&gt;
        &lt;x-tab-heading name="analytics"&gt;Analytics&lt;/x-tab-heading&gt;
        &lt;x-tab-heading name="reports"&gt;Reports&lt;/x-tab-heading&gt;
    &lt;/x-slot:headings&gt;
    &lt;x-tab-body&gt;
        &lt;x-tab-content name="overview" active&gt;View your project overview and recent activity.&lt;/x-tab-content&gt;
        &lt;x-tab-content name="analytics"&gt;Track your metrics and analyze performance data.&lt;/x-tab-content&gt;
        &lt;x-tab-content name="reports"&gt;Generate and download detailed reports.&lt;/x-tab-content&gt;
    &lt;/x-tab-body&gt;
&lt;/x-tabs&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Secondary</h2>
    <div class="cd-example__stage" style="display:block">
        <x-tabs name="docs-tabs-secondary" variant="secondary" :scrollable="false" style="width:100%;max-width:28rem">
            <x-slot:headings>
                <x-tab-heading name="dt-s-overview" active>Overview</x-tab-heading>
                <x-tab-heading name="dt-s-analytics">Analytics</x-tab-heading>
                <x-tab-heading name="dt-s-reports">Reports</x-tab-heading>
            </x-slot:headings>
            <x-tab-body>
                <x-tab-content name="dt-s-overview" active>View your project overview and recent activity.</x-tab-content>
                <x-tab-content name="dt-s-analytics">Track your metrics and analyze performance data.</x-tab-content>
                <x-tab-content name="dt-s-reports">Generate and download detailed reports.</x-tab-content>
            </x-tab-body>
        </x-tabs>
    </div>
<pre class="cd-code"><code>&lt;x-tabs name="secondary" variant="secondary"&gt;
    &lt;x-slot:headings&gt;
        &lt;x-tab-heading name="overview" active&gt;Overview&lt;/x-tab-heading&gt;
        &lt;x-tab-heading name="analytics"&gt;Analytics&lt;/x-tab-heading&gt;
    &lt;/x-slot:headings&gt;
    &lt;x-tab-body&gt;...&lt;/x-tab-body&gt;
&lt;/x-tabs&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Vertical</h2>
    <div class="cd-example__stage" style="display:block">
        <x-tabs name="docs-tabs-vertical" orientation="vertical" :scrollable="false" style="width:100%;max-width:32rem">
            <x-slot:headings>
                <x-tab-heading name="dt-v-account" active>Account</x-tab-heading>
                <x-tab-heading name="dt-v-security">Security</x-tab-heading>
                <x-tab-heading name="dt-v-notifications">Notifications</x-tab-heading>
                <x-tab-heading name="dt-v-billing">Billing</x-tab-heading>
            </x-slot:headings>
            <x-tab-body>
                <x-tab-content name="dt-v-account" active><h3 style="margin-bottom:.5rem;font-weight:600">Account Settings</h3><p style="font-size:.875rem;opacity:.7">Manage your account information and preferences.</p></x-tab-content>
                <x-tab-content name="dt-v-security"><h3 style="margin-bottom:.5rem;font-weight:600">Security Settings</h3><p style="font-size:.875rem;opacity:.7">Configure two-factor authentication and password settings.</p></x-tab-content>
                <x-tab-content name="dt-v-notifications"><h3 style="margin-bottom:.5rem;font-weight:600">Notification Preferences</h3><p style="font-size:.875rem;opacity:.7">Choose how and when you want to receive notifications.</p></x-tab-content>
                <x-tab-content name="dt-v-billing"><h3 style="margin-bottom:.5rem;font-weight:600">Billing Information</h3><p style="font-size:.875rem;opacity:.7">View and manage your subscription and payment methods.</p></x-tab-content>
            </x-tab-body>
        </x-tabs>
    </div>
<pre class="cd-code"><code>&lt;x-tabs name="vertical" orientation="vertical"&gt;
    &lt;x-slot:headings&gt;
        &lt;x-tab-heading name="account" active&gt;Account&lt;/x-tab-heading&gt;
        &lt;x-tab-heading name="security"&gt;Security&lt;/x-tab-heading&gt;
    &lt;/x-slot:headings&gt;
    &lt;x-tab-body&gt;...&lt;/x-tab-body&gt;
&lt;/x-tabs&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Secondary Vertical</h2>
    <div class="cd-example__stage" style="display:block">
        <x-tabs name="docs-tabs-sv" orientation="vertical" variant="secondary" :scrollable="false" style="width:100%;max-width:32rem">
            <x-slot:headings>
                <x-tab-heading name="dt-sv-account" active>Account</x-tab-heading>
                <x-tab-heading name="dt-sv-security">Security</x-tab-heading>
                <x-tab-heading name="dt-sv-notifications">Notifications</x-tab-heading>
                <x-tab-heading name="dt-sv-billing">Billing</x-tab-heading>
            </x-slot:headings>
            <x-tab-body>
                <x-tab-content name="dt-sv-account" active><h3 style="margin-bottom:.5rem;font-weight:600">Account Settings</h3><p style="font-size:.875rem;opacity:.7">Manage your account information and preferences.</p></x-tab-content>
                <x-tab-content name="dt-sv-security"><h3 style="margin-bottom:.5rem;font-weight:600">Security Settings</h3><p style="font-size:.875rem;opacity:.7">Configure two-factor authentication and password settings.</p></x-tab-content>
                <x-tab-content name="dt-sv-notifications"><h3 style="margin-bottom:.5rem;font-weight:600">Notification Preferences</h3><p style="font-size:.875rem;opacity:.7">Choose how and when you want to receive notifications.</p></x-tab-content>
                <x-tab-content name="dt-sv-billing"><h3 style="margin-bottom:.5rem;font-weight:600">Billing Information</h3><p style="font-size:.875rem;opacity:.7">View and manage your subscription and payment methods.</p></x-tab-content>
            </x-tab-body>
        </x-tabs>
    </div>
<pre class="cd-code"><code>&lt;x-tabs name="sv" orientation="vertical" variant="secondary"&gt;
    &lt;x-slot:headings&gt;
        &lt;x-tab-heading name="account" active&gt;Account&lt;/x-tab-heading&gt;
        &lt;x-tab-heading name="security"&gt;Security&lt;/x-tab-heading&gt;
    &lt;/x-slot:headings&gt;
    &lt;x-tab-body&gt;...&lt;/x-tab-body&gt;
&lt;/x-tabs&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Separator</h2>
    <div class="cd-example__stage" style="display:block">
        <x-tabs name="docs-tabs-sep" :scrollable="false" style="width:100%;max-width:28rem">
            <x-slot:headings>
                <x-tab-heading name="dt-sep-overview" active>Overview</x-tab-heading>
                <x-tab-heading name="dt-sep-analytics">Analytics</x-tab-heading>
                <x-tab-heading name="dt-sep-reports">Reports</x-tab-heading>
            </x-slot:headings>
            <x-tab-body>
                <x-tab-content name="dt-sep-overview" active>View your project overview and recent activity.</x-tab-content>
                <x-tab-content name="dt-sep-analytics">Track your metrics and analyze performance data.</x-tab-content>
                <x-tab-content name="dt-sep-reports">Generate and download detailed reports.</x-tab-content>
            </x-tab-body>
        </x-tabs>
    </div>
<pre class="cd-code"><code>&lt;x-tabs name="sep"&gt;
    &lt;x-slot:headings&gt;
        &lt;x-tab-heading name="overview" active&gt;Overview&lt;/x-tab-heading&gt;
        &lt;x-tab-heading name="analytics"&gt;Analytics&lt;/x-tab-heading&gt;
        &lt;x-tab-heading name="reports"&gt;Reports&lt;/x-tab-heading&gt;
    &lt;/x-slot:headings&gt;
    &lt;x-tab-body&gt;...&lt;/x-tab-body&gt;
&lt;/x-tabs&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Disabled</h2>
    <div class="cd-example__stage" style="display:block">
        <x-tabs name="docs-tabs-disabled" :scrollable="false" style="width:100%;max-width:28rem">
            <x-slot:headings>
                <x-tab-heading name="dt-d-active" active>Active</x-tab-heading>
                <x-tab-heading name="dt-d-disabled" :disabled="true">Disabled</x-tab-heading>
                <x-tab-heading name="dt-d-available">Available</x-tab-heading>
            </x-slot:headings>
            <x-tab-body>
                <x-tab-content name="dt-d-active" active>This tab is active and can be selected.</x-tab-content>
                <x-tab-content name="dt-d-disabled">This content cannot be accessed.</x-tab-content>
                <x-tab-content name="dt-d-available">This tab is also available for selection.</x-tab-content>
            </x-tab-body>
        </x-tabs>
    </div>
<pre class="cd-code"><code>&lt;x-tabs name="disabled"&gt;
    &lt;x-slot:headings&gt;
        &lt;x-tab-heading name="active" active&gt;Active&lt;/x-tab-heading&gt;
        &lt;x-tab-heading name="disabled" :disabled="true"&gt;Disabled&lt;/x-tab-heading&gt;
        &lt;x-tab-heading name="available"&gt;Available&lt;/x-tab-heading&gt;
    &lt;/x-slot:headings&gt;
    &lt;x-tab-body&gt;...&lt;/x-tab-body&gt;
&lt;/x-tabs&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Overflow</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="width:25rem;max-width:100%">
            <x-tabs name="docs-tabs-overflow">
                <x-slot:headings>
                    <x-tab-heading name="dt-o-overview" active>Overview</x-tab-heading>
                    <x-tab-heading name="dt-o-analytics">Analytics</x-tab-heading>
                    <x-tab-heading name="dt-o-reports">Reports</x-tab-heading>
                    <x-tab-heading name="dt-o-performance">Performance</x-tab-heading>
                    <x-tab-heading name="dt-o-engagement">Engagement</x-tab-heading>
                    <x-tab-heading name="dt-o-audience">Audience</x-tab-heading>
                    <x-tab-heading name="dt-o-acquisition">Acquisition</x-tab-heading>
                    <x-tab-heading name="dt-o-retention">Retention</x-tab-heading>
                    <x-tab-heading name="dt-o-settings">Settings</x-tab-heading>
                </x-slot:headings>
                <x-tab-body>
                    <x-tab-content name="dt-o-overview" active>Overview panel content.</x-tab-content>
                    <x-tab-content name="dt-o-analytics">Analytics panel content.</x-tab-content>
                    <x-tab-content name="dt-o-reports">Reports panel content.</x-tab-content>
                    <x-tab-content name="dt-o-performance">Performance panel content.</x-tab-content>
                    <x-tab-content name="dt-o-engagement">Engagement panel content.</x-tab-content>
                    <x-tab-content name="dt-o-audience">Audience panel content.</x-tab-content>
                    <x-tab-content name="dt-o-acquisition">Acquisition panel content.</x-tab-content>
                    <x-tab-content name="dt-o-retention">Retention panel content.</x-tab-content>
                    <x-tab-content name="dt-o-settings">Settings panel content.</x-tab-content>
                </x-tab-body>
            </x-tabs>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-tabs name="overflow"&gt;
    &lt;x-slot:headings&gt;
        &lt;x-tab-heading name="overview" active&gt;Overview&lt;/x-tab-heading&gt;
    &lt;/x-slot:headings&gt;
    &lt;x-tab-body&gt;...&lt;/x-tab-body&gt;
&lt;/x-tabs&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Custom Render (links)</h2>
    <div class="cd-example__stage" style="display:block">
        <x-tabs name="docs-tabs-links" :scrollable="false" style="width:100%;max-width:28rem">
            <x-slot:headings>
                <x-tab-heading name="dt-l-getting-started" url="/docs/react/getting-started" active>Getting Started</x-tab-heading>
                <x-tab-heading name="dt-l-components" url="/docs/react/components">Components</x-tab-heading>
                <x-tab-heading name="dt-l-releases" url="/docs/react/releases">Releases</x-tab-heading>
            </x-slot:headings>
            <x-tab-body>
                <x-tab-content name="dt-l-getting-started" active>Getting Started panel.</x-tab-content>
                <x-tab-content name="dt-l-components">Components panel.</x-tab-content>
                <x-tab-content name="dt-l-releases">Releases panel.</x-tab-content>
            </x-tab-body>
        </x-tabs>
    </div>
<pre class="cd-code"><code>&lt;x-tab-heading name="getting-started" url="/docs/react/getting-started" active&gt;Getting Started&lt;/x-tab-heading&gt;
&lt;x-tab-heading name="components" url="/docs/react/components"&gt;Components&lt;/x-tab-heading&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <p class="cd__lead" style="margin-top:0"><code>&lt;x-tabs&gt;</code></p>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>tabs</code></td><td>Unique id root for the tablist and panels</td></tr>
            <tr><td><code>variant</code></td><td><code>segment | secondary | underline | pills</code></td><td><code>segment</code></td><td>Visual style of the tablist</td></tr>
            <tr><td><code>orientation</code></td><td><code>horizontal | vertical</code></td><td><code>horizontal</code></td><td>Layout direction of the tabs</td></tr>
            <tr><td><code>scrollable</code></td><td><code>boolean</code></td><td><code>true</code></td><td>Enable scroll shadows and chevron controls on overflow</td></tr>
            <tr><td><code>headings</code></td><td><code>slot</code></td><td>—</td><td>Named slot holding the <code>&lt;x-tab-heading&gt;</code> items</td></tr>
        </tbody>
    </table>
    <p class="cd__lead" style="margin-top:1rem"><code>&lt;x-tab-heading&gt;</code></p>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>tab</code></td><td>Must match the paired <code>&lt;x-tab-content&gt;</code> name</td></tr>
            <tr><td><code>active</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether this tab is selected initially</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the tab is disabled</td></tr>
            <tr><td><code>url</code></td><td><code>string</code></td><td>—</td><td>Render the tab as a link to this URL</td></tr>
            <tr><td><code>icon</code></td><td><code>string</code></td><td>—</td><td>Leading icon path (e.g. <code>sl.linear.settings</code>)</td></tr>
            <tr><td><code>badge</code></td><td><code>string</code></td><td>—</td><td>Trailing badge text</td></tr>
        </tbody>
    </table>
    <p class="cd__lead" style="margin-top:1rem"><code>&lt;x-tab-content&gt;</code> (inside <code>&lt;x-tab-body&gt;</code>)</p>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>name</code></td><td><code>string</code></td><td><code>tab</code></td><td>Must match the paired <code>&lt;x-tab-heading&gt;</code> name</td></tr>
            <tr><td><code>active</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether this panel is visible initially</td></tr>
        </tbody>
    </table>
</div>
