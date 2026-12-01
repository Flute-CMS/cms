<p class="cd__lead">A modal dialog that interrupts the user with important content and expects a deliberate response. Built on the native <code>&lt;dialog&gt;</code> element with the <code>alertdialog</code> role.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage">
        <x-button type="danger" data-modal-open="docs-ad-default">Delete Project</x-button>
        <x-alert-dialog id="docs-ad-default" title="Delete project permanently?" iconVariant="danger">
            <x-slot:icon><x-icon path="sl.linear.trash-bin-minimalistic" /></x-slot:icon>
            This will permanently delete <strong>My Awesome Project</strong> and all of its data. This action cannot be undone.
            <x-slot:footer>
                <x-button type="tertiary" data-modal-close="docs-ad-default">Cancel</x-button>
                <x-button type="danger" data-modal-close="docs-ad-default">Delete Project</x-button>
            </x-slot:footer>
        </x-alert-dialog>
    </div>
<pre class="cd-code"><code>&lt;x-button type="danger" data-modal-open="ad-default"&gt;Delete Project&lt;/x-button&gt;
&lt;x-alert-dialog id="ad-default" title="Delete project permanently?" iconVariant="danger"&gt;
    &lt;x-slot:icon&gt;&lt;x-icon path="sl.linear.trash-bin-minimalistic" /&gt;&lt;/x-slot:icon&gt;
    This will permanently delete &lt;strong&gt;My Awesome Project&lt;/strong&gt; and all of its data.
    &lt;x-slot:footer&gt;
        &lt;x-button type="tertiary" data-modal-close="ad-default"&gt;Cancel&lt;/x-button&gt;
        &lt;x-button type="danger" data-modal-close="ad-default"&gt;Delete Project&lt;/x-button&gt;
    &lt;/x-slot:footer&gt;
&lt;/x-alert-dialog&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Statuses</h2>
    <div class="cd-example__stage">
        <x-button data-modal-open="docs-ad-accent">Sign Out</x-button>
        <x-button data-modal-open="docs-ad-success">Complete Task</x-button>
        <x-button data-modal-open="docs-ad-warning">Discard Changes</x-button>
        <x-button data-modal-open="docs-ad-danger">Delete Account</x-button>

        <x-alert-dialog id="docs-ad-accent" title="Sign out of your account?" iconVariant="accent">
            <x-slot:icon><x-icon path="sl.linear.logout-2" /></x-slot:icon>
            You'll need to sign in again to access your account. Any unsaved changes will be lost.
            <x-slot:footer>
                <x-button type="tertiary" data-modal-close="docs-ad-accent">Stay Signed In</x-button>
                <x-button data-modal-close="docs-ad-accent">Sign Out</x-button>
            </x-slot:footer>
        </x-alert-dialog>
        <x-alert-dialog id="docs-ad-success" title="Complete this task?" iconVariant="success">
            <x-slot:icon><x-icon path="sl.linear.check-circle" /></x-slot:icon>
            This will mark the task as complete and notify all team members. The task will be moved to your completed list.
            <x-slot:footer>
                <x-button type="tertiary" data-modal-close="docs-ad-success">Not Yet</x-button>
                <x-button data-modal-close="docs-ad-success">Mark Complete</x-button>
            </x-slot:footer>
        </x-alert-dialog>
        <x-alert-dialog id="docs-ad-warning" title="Discard unsaved changes?" iconVariant="warning">
            <x-slot:icon><x-icon path="sl.linear.danger-triangle" /></x-slot:icon>
            You have unsaved changes that will be permanently lost. Are you sure you want to discard them?
            <x-slot:footer>
                <x-button type="tertiary" data-modal-close="docs-ad-warning">Keep Editing</x-button>
                <x-button data-modal-close="docs-ad-warning">Discard</x-button>
            </x-slot:footer>
        </x-alert-dialog>
        <x-alert-dialog id="docs-ad-danger" title="Delete your account?" iconVariant="danger">
            <x-slot:icon><x-icon path="sl.linear.danger-circle" /></x-slot:icon>
            This will permanently delete your account and remove all your data from our servers. This action is irreversible.
            <x-slot:footer>
                <x-button type="tertiary" data-modal-close="docs-ad-danger">Cancel</x-button>
                <x-button type="danger" data-modal-close="docs-ad-danger">Delete Account</x-button>
            </x-slot:footer>
        </x-alert-dialog>
    </div>
<pre class="cd-code"><code>&lt;x-alert-dialog id="ad-warning" title="Discard unsaved changes?" iconVariant="warning"&gt;
    &lt;x-slot:icon&gt;&lt;x-icon path="sl.linear.danger-triangle" /&gt;&lt;/x-slot:icon&gt;
    You have unsaved changes that will be permanently lost.
    &lt;x-slot:footer&gt;
        &lt;x-button type="tertiary" data-modal-close="ad-warning"&gt;Keep Editing&lt;/x-button&gt;
        &lt;x-button data-modal-close="ad-warning"&gt;Discard&lt;/x-button&gt;
    &lt;/x-slot:footer&gt;
&lt;/x-alert-dialog&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Backdrop Variants</h2>
    <div class="cd-example__stage">
        @foreach(['opaque' => 'Opaque', 'blur' => 'Blur', 'transparent' => 'Transparent'] as $bk => $label)
            <x-button type="secondary" data-modal-open="docs-ad-bk-{{ $bk }}">{{ $label }}</x-button>
            <x-alert-dialog id="docs-ad-bk-{{ $bk }}" title="Backdrop: {{ $label }}" iconVariant="accent" backdrop="{{ $bk }}">
                <x-slot:icon><x-icon path="sl.linear.info-circle" /></x-slot:icon>
                The <code>{{ $bk }}</code> backdrop variant controls how the page behind the dialog is obscured.
                <x-slot:footer>
                    <x-button type="tertiary" data-modal-close="docs-ad-bk-{{ $bk }}">Cancel</x-button>
                    <x-button data-modal-close="docs-ad-bk-{{ $bk }}">Confirm</x-button>
                </x-slot:footer>
            </x-alert-dialog>
        @endforeach
    </div>
<pre class="cd-code"><code>&lt;x-alert-dialog id="ad-blur" title="Backdrop: Blur" backdrop="blur"&gt; ... &lt;/x-alert-dialog&gt;
&lt;!-- backdrop = opaque | blur | transparent --&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Sizes</h2>
    <div class="cd-example__stage">
        @foreach(['xs' => 'Xs', 'sm' => 'Sm', 'md' => 'Md', 'lg' => 'Lg', 'cover' => 'Cover'] as $sz => $label)
            <x-button type="secondary" data-modal-open="docs-ad-sz-{{ $sz }}">{{ $label }}</x-button>
            <x-alert-dialog id="docs-ad-sz-{{ $sz }}" title="Size: {{ $label }}" size="{{ $sz }}">
                <x-slot:icon><x-icon path="sl.linear.rocket" /></x-slot:icon>
                This alert dialog uses the <code>{{ $sz }}</code> size variant. On desktop each size provides a different maximum width; on mobile all sizes adapt to near full-width.
                <x-slot:footer>
                    <x-button type="tertiary" data-modal-close="docs-ad-sz-{{ $sz }}">Cancel</x-button>
                    <x-button data-modal-close="docs-ad-sz-{{ $sz }}">Confirm</x-button>
                </x-slot:footer>
            </x-alert-dialog>
        @endforeach
    </div>
<pre class="cd-code"><code>&lt;x-alert-dialog id="ad-lg" title="Size: Lg" size="lg"&gt; ... &lt;/x-alert-dialog&gt;
&lt;!-- size = xs | sm | md | lg | cover --&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Placements</h2>
    <div class="cd-example__stage">
        @foreach(['auto' => 'Auto', 'top' => 'Top', 'center' => 'Center', 'bottom' => 'Bottom'] as $pl => $label)
            <x-button type="secondary" data-modal-open="docs-ad-pl-{{ $pl }}">{{ $label }}</x-button>
            <x-alert-dialog id="docs-ad-pl-{{ $pl }}" title="{{ $label }} Placement" iconVariant="accent" placement="{{ $pl }}">
                <x-slot:icon><x-icon path="sl.linear.info-circle" /></x-slot:icon>
                This dialog is positioned at the <code>{{ $pl }}</code> of the viewport. Auto sits at the bottom on mobile and centered on desktop.
                <x-slot:footer>
                    <x-button type="tertiary" data-modal-close="docs-ad-pl-{{ $pl }}">Cancel</x-button>
                    <x-button data-modal-close="docs-ad-pl-{{ $pl }}">Confirm</x-button>
                </x-slot:footer>
            </x-alert-dialog>
        @endforeach
    </div>
<pre class="cd-code"><code>&lt;x-alert-dialog id="ad-top" title="Top Placement" placement="top"&gt; ... &lt;/x-alert-dialog&gt;
&lt;!-- placement = auto | top | center | bottom --&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Close Button</h2>
    <div class="cd-example__stage">
        <x-button type="secondary" data-modal-open="docs-ad-close-btn">Show Information</x-button>
        <x-alert-dialog id="docs-ad-close-btn" title="Less critical information" iconVariant="accent">
            <x-slot:icon><x-icon path="sl.linear.info-circle" /></x-slot:icon>
            For less critical confirmations, both the close button and backdrop dismissal are enabled. This provides users with multiple ways to exit the dialog.
            <x-slot:footer>
                <x-button type="tertiary" data-modal-close="docs-ad-close-btn">Cancel</x-button>
                <x-button data-modal-close="docs-ad-close-btn">Confirm</x-button>
            </x-slot:footer>
        </x-alert-dialog>
    </div>
<pre class="cd-code"><code>&lt;x-alert-dialog id="ad-info" title="Less critical information" iconVariant="accent"&gt; ... &lt;/x-alert-dialog&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Dismiss Behavior</h2>
    <div class="cd-example__stage">
        <x-button type="secondary" data-modal-open="docs-ad-dismiss">Open Alert Dialog</x-button>
        <x-alert-dialog id="docs-ad-dismiss" title="closeOnOverlay = false" iconVariant="danger" :closeOnOverlay="false">
            <x-slot:icon><x-icon path="sl.linear.danger-circle" /></x-slot:icon>
            Try clicking outside this alert dialog on the overlay — it won't close. Alert dialogs typically require explicit action, so set <code>closeOnOverlay="false"</code> for critical confirmations.
            <x-slot:footer>
                <x-button type="tertiary" data-modal-close="docs-ad-dismiss">Cancel</x-button>
                <x-button data-modal-close="docs-ad-dismiss">Confirm</x-button>
            </x-slot:footer>
        </x-alert-dialog>
    </div>
<pre class="cd-code"><code>&lt;x-alert-dialog id="ad-strict" title="Cannot dismiss by backdrop" :closeOnOverlay="false"&gt;
    ...
&lt;/x-alert-dialog&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Close Methods</h2>
    <div class="cd-example__stage">
        <x-button type="secondary" data-modal-open="docs-ad-methods">Open Dialog</x-button>
        <x-alert-dialog id="docs-ad-methods" title="Using data-modal-close" iconVariant="accent">
            <x-slot:icon><x-icon path="sl.linear.info-circle" /></x-slot:icon>
            Add <code>data-modal-close="&lt;id&gt;"</code> to any button inside the dialog (the Blade equivalent of upstream <code>slot="close"</code>). Both buttons below close the dialog automatically.
            <x-slot:footer>
                <x-button type="tertiary" data-modal-close="docs-ad-methods">Cancel</x-button>
                <x-button data-modal-close="docs-ad-methods">Confirm</x-button>
            </x-slot:footer>
        </x-alert-dialog>
    </div>
<pre class="cd-code"><code>&lt;x-button data-modal-close="ad-x"&gt;Confirm&lt;/x-button&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Custom Trigger</h2>
    <div class="cd-example__stage">
        <button type="button" data-modal-open="docs-ad-custom-trigger" style="display:flex;align-items:center;gap:12px;border:1px solid var(--border,#e5e7eb);border-radius:16px;padding:16px;background:var(--surface,#fff);cursor:pointer;text-align:left">
            <span style="display:flex;width:48px;height:48px;flex:0 0 auto;align-items:center;justify-content:center;border-radius:12px;background:var(--danger-soft,#fee2e2);color:var(--danger,#dc2626)"><x-icon path="sl.linear.trash-bin-minimalistic" /></span>
            <span style="display:flex;flex-direction:column;gap:2px">
                <span style="font-size:14px;font-weight:600">Delete Item</span>
                <span style="font-size:12px;color:var(--muted,#6b7280)">Permanently remove this item</span>
            </span>
        </button>
        <x-alert-dialog id="docs-ad-custom-trigger" title="Delete this item?" iconVariant="danger">
            <x-slot:icon><x-icon path="sl.linear.trash-bin-minimalistic" /></x-slot:icon>
            Any element carrying <code>data-modal-open</code> becomes a trigger — this card-style trigger uses an icon and descriptive text instead of a standard button.
            <x-slot:footer>
                <x-button type="tertiary" data-modal-close="docs-ad-custom-trigger">Cancel</x-button>
                <x-button type="danger" data-modal-close="docs-ad-custom-trigger">Delete Item</x-button>
            </x-slot:footer>
        </x-alert-dialog>
    </div>
<pre class="cd-code"><code>&lt;button type="button" data-modal-open="ad-item" class="my-card-trigger"&gt; ... &lt;/button&gt;
&lt;x-alert-dialog id="ad-item" title="Delete this item?" iconVariant="danger"&gt; ... &lt;/x-alert-dialog&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Custom Icon</h2>
    <div class="cd-example__stage">
        <x-button type="secondary" data-modal-open="docs-ad-custom-icon">Reset Password</x-button>
        <x-alert-dialog id="docs-ad-custom-icon" title="Reset your password?" iconVariant="warning">
            <x-slot:icon><x-icon path="sl.linear.lock-unlocked" /></x-slot:icon>
            We'll send a password reset link to your email address. You'll need to create a new password to regain access to your account.
            <x-slot:footer>
                <x-button type="tertiary" data-modal-close="docs-ad-custom-icon">Cancel</x-button>
                <x-button data-modal-close="docs-ad-custom-icon">Send Reset Link</x-button>
            </x-slot:footer>
        </x-alert-dialog>
    </div>
<pre class="cd-code"><code>&lt;x-alert-dialog id="ad-reset" title="Reset your password?" iconVariant="warning"&gt;
    &lt;x-slot:icon&gt;&lt;x-icon path="sl.linear.lock-unlocked" /&gt;&lt;/x-slot:icon&gt;
    ...
&lt;/x-alert-dialog&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>id</code></td><td><code>string</code></td><td><code>alert-dialog</code></td><td>Unique id; targeted by <code>data-modal-open</code> / <code>data-modal-close</code></td></tr>
            <tr><td><code>title</code></td><td><code>string</code></td><td>—</td><td>Heading rendered in the dialog header</td></tr>
            <tr><td><code>icon</code></td><td><code>slot</code></td><td>—</td><td>Header icon markup (pass via <code>&lt;x-slot:icon&gt;</code>)</td></tr>
            <tr><td><code>iconVariant</code></td><td><code>default | accent | success | warning | danger</code></td><td><code>default</code></td><td>Colour of the icon badge</td></tr>
            <tr><td><code>size</code></td><td><code>xs | sm | md | lg | cover</code></td><td><code>md</code></td><td>Maximum width of the dialog</td></tr>
            <tr><td><code>placement</code></td><td><code>auto | top | center | bottom</code></td><td><code>auto</code></td><td>Vertical position in the viewport</td></tr>
            <tr><td><code>backdrop</code></td><td><code>opaque | blur | transparent</code></td><td><code>opaque</code></td><td>How the page behind is obscured</td></tr>
            <tr><td><code>scroll</code></td><td><code>inside | outside</code></td><td><code>inside</code></td><td>Where overflowing content scrolls</td></tr>
            <tr><td><code>closeOnOverlay</code></td><td><code>boolean</code></td><td><code>true</code></td><td>Allow dismissing by clicking the backdrop</td></tr>
            <tr><td><code>footer</code></td><td><code>slot</code></td><td>—</td><td>Action row (pass via <code>&lt;x-slot:footer&gt;</code>)</td></tr>
        </tbody>
    </table>
</div>
