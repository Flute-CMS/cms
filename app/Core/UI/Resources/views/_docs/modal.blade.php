<p class="cd__lead">A dialog overlay built on the native <code>&lt;dialog&gt;</code> element. Any element with <code>data-modal-open="&lt;id&gt;"</code> opens it; <code>data-modal-close="&lt;id&gt;"</code> closes it.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage">
        <x-button type="secondary" data-modal-open="docs-modal-default">Open Modal</x-button>
        <x-modal id="docs-modal-default" title="Welcome to Flute UI">
            <x-slot:icon><x-icon path="sl.linear.rocket" /></x-slot:icon>
            A beautiful, fast, and modern UI kit for building accessible and customizable web applications with ease.
            <x-slot:footer>
                <x-button block data-modal-close="docs-modal-default">Continue</x-button>
            </x-slot:footer>
        </x-modal>
    </div>
<pre class="cd-code"><code>&lt;x-button type="secondary" data-modal-open="welcome"&gt;Open Modal&lt;/x-button&gt;
&lt;x-modal id="welcome" title="Welcome to Flute UI"&gt;
    &lt;x-slot:icon&gt;&lt;x-icon path="sl.linear.rocket" /&gt;&lt;/x-slot:icon&gt;
    A beautiful, fast, and modern UI kit for building web applications.
    &lt;x-slot:footer&gt;
        &lt;x-button block data-modal-close="welcome"&gt;Continue&lt;/x-button&gt;
    &lt;/x-slot:footer&gt;
&lt;/x-modal&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Sizes</h2>
    <div class="cd-example__stage">
        @foreach(['xs' => 'Xs', 'sm' => 'Sm', 'md' => 'Md', 'lg' => 'Lg', 'cover' => 'Cover', 'full' => 'Full'] as $sz => $label)
            <x-button type="secondary" data-modal-open="docs-modal-sz-{{ $sz }}">{{ $label }}</x-button>
            <x-modal id="docs-modal-sz-{{ $sz }}" title="Size: {{ $label }}" size="{{ $sz }}">
                <x-slot:icon><x-icon path="sl.linear.rocket" /></x-slot:icon>
                This modal uses the <code>{{ $sz }}</code> size variant. On desktop each size provides a different maximum width; on mobile all sizes adapt to near full-width. <code>cover</code> keeps margins and rounded corners, <code>full</code> occupies the entire viewport.
                <x-slot:footer>
                    <x-button type="secondary" data-modal-close="docs-modal-sz-{{ $sz }}">Cancel</x-button>
                    <x-button data-modal-close="docs-modal-sz-{{ $sz }}">Confirm</x-button>
                </x-slot:footer>
            </x-modal>
        @endforeach
    </div>
<pre class="cd-code"><code>&lt;x-modal id="m-lg" title="Size: Lg" size="lg"&gt; ... &lt;/x-modal&gt;
&lt;!-- size = xs | sm | md | lg | cover | full --&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Placements</h2>
    <div class="cd-example__stage">
        @foreach(['auto' => 'Auto', 'top' => 'Top', 'center' => 'Center', 'bottom' => 'Bottom'] as $pl => $label)
            <x-button type="secondary" data-modal-open="docs-modal-pl-{{ $pl }}">{{ $label }}</x-button>
            <x-modal id="docs-modal-pl-{{ $pl }}" title="Placement: {{ $label }}" placement="{{ $pl }}">
                <x-slot:icon><x-icon path="sl.linear.rocket" /></x-slot:icon>
                This modal uses the <code>{{ $pl }}</code> placement option. Try different placements to see how the modal positions itself on the screen.
                <x-slot:footer>
                    <x-button block data-modal-close="docs-modal-pl-{{ $pl }}">Continue</x-button>
                </x-slot:footer>
            </x-modal>
        @endforeach
    </div>
<pre class="cd-code"><code>&lt;x-modal id="m-top" title="Placement: Top" placement="top"&gt; ... &lt;/x-modal&gt;
&lt;!-- placement = auto | top | center | bottom --&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Backdrop Variants</h2>
    <div class="cd-example__stage">
        @foreach(['opaque' => 'Opaque', 'blur' => 'Blur', 'transparent' => 'Transparent'] as $bk => $label)
            <x-button type="secondary" data-modal-open="docs-modal-bk-{{ $bk }}">{{ $label }}</x-button>
            <x-modal id="docs-modal-bk-{{ $bk }}" title="Backdrop: {{ $label }}" backdrop="{{ $bk }}">
                <x-slot:icon><x-icon path="sl.linear.rocket" /></x-slot:icon>
                This modal uses the <code>{{ $bk }}</code> backdrop variant. Compare the effects: opaque provides full opacity, blur adds a backdrop filter, and transparent removes the background.
                <x-slot:footer>
                    <x-button block data-modal-close="docs-modal-bk-{{ $bk }}">Continue</x-button>
                </x-slot:footer>
            </x-modal>
        @endforeach
    </div>
<pre class="cd-code"><code>&lt;x-modal id="m-blur" title="Backdrop: Blur" backdrop="blur"&gt; ... &lt;/x-modal&gt;
&lt;!-- backdrop = opaque | blur | transparent --&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Scroll Behavior</h2>
    <div class="cd-example__stage">
        @foreach(['inside' => 'Inside', 'outside' => 'Outside'] as $sc => $label)
            <x-button type="secondary" data-modal-open="docs-modal-sc-{{ $sc }}">Open Modal ({{ $label }})</x-button>
            <x-modal id="docs-modal-sc-{{ $sc }}" title="Scroll: {{ $label }}" scroll="{{ $sc }}">
                Compare scroll behaviors — <code>inside</code> keeps content scrollable within the modal, <code>outside</code> allows page scrolling.
                @for($i = 1; $i <= 20; $i++)
                    <p style="margin:0 0 12px">Paragraph {{ $i }}: Lorem ipsum dolor sit amet, consectetur adipiscing elit. Nullam pulvinar risus non risus hendrerit venenatis.</p>
                @endfor
                <x-slot:footer>
                    <x-button type="secondary" data-modal-close="docs-modal-sc-{{ $sc }}">Cancel</x-button>
                    <x-button data-modal-close="docs-modal-sc-{{ $sc }}">Confirm</x-button>
                </x-slot:footer>
            </x-modal>
        @endforeach
    </div>
<pre class="cd-code"><code>&lt;x-modal id="m-scroll" title="Scroll: Inside" scroll="inside"&gt; ... &lt;/x-modal&gt;
&lt;!-- scroll = inside | outside --&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Form</h2>
    <div class="cd-example__stage">
        <x-button type="secondary" data-modal-open="docs-modal-form">Open Contact Form</x-button>
        <x-modal id="docs-modal-form" title="Contact Us" size="md" iconVariant="accent">
            <x-slot:icon><x-icon path="sl.linear.letter" /></x-slot:icon>
            <div style="display:flex;flex-direction:column;gap:16px">
                <x-textfield name="name" type="text" variant="secondary" fullWidth label="Name" placeholder="Enter your name" />
                <x-textfield name="email" type="email" variant="secondary" fullWidth label="Email" placeholder="Enter your email" />
                <x-textfield name="phone" type="tel" variant="secondary" fullWidth label="Phone" placeholder="Enter your phone number" />
                <x-textfield name="message" type="text" variant="secondary" fullWidth label="Message" placeholder="Enter your message" />
            </div>
            <x-slot:footer>
                <x-button type="secondary" data-modal-close="docs-modal-form">Cancel</x-button>
                <x-button data-modal-close="docs-modal-form">Send Message</x-button>
            </x-slot:footer>
        </x-modal>
    </div>
<pre class="cd-code"><code>&lt;x-modal id="contact" title="Contact Us" iconVariant="accent"&gt;
    &lt;x-slot:icon&gt;&lt;x-icon path="sl.linear.letter" /&gt;&lt;/x-slot:icon&gt;
    &lt;x-textfield name="name" variant="secondary" fullWidth label="Name" placeholder="Enter your name" /&gt;
    &lt;x-textfield name="email" type="email" variant="secondary" fullWidth label="Email" placeholder="Enter your email" /&gt;
    &lt;x-slot:footer&gt;
        &lt;x-button type="secondary" data-modal-close="contact"&gt;Cancel&lt;/x-button&gt;
        &lt;x-button data-modal-close="contact"&gt;Send Message&lt;/x-button&gt;
    &lt;/x-slot:footer&gt;
&lt;/x-modal&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Close Methods</h2>
    <div class="cd-example__stage">
        <x-button type="secondary" data-modal-open="docs-modal-close">Open Modal</x-button>
        <x-modal id="docs-modal-close" title="Using data-modal-close" iconVariant="accent">
            <x-slot:icon><x-icon path="sl.linear.info-circle" /></x-slot:icon>
            The simplest way to close a modal. Add <code>data-modal-close="&lt;id&gt;"</code> to any button inside the modal (the Blade equivalent of upstream <code>slot="close"</code>). Both buttons below close it automatically. The <code>×</code> trigger and ESC key also work.
            <x-slot:footer>
                <x-button type="secondary" data-modal-close="docs-modal-close">Cancel</x-button>
                <x-button data-modal-close="docs-modal-close">Confirm</x-button>
            </x-slot:footer>
        </x-modal>
    </div>
<pre class="cd-code"><code>&lt;x-button data-modal-close="m-x"&gt;Confirm&lt;/x-button&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Dismiss Behavior</h2>
    <div class="cd-example__stage">
        <x-button type="secondary" data-modal-open="docs-modal-dismiss">Open Modal</x-button>
        <x-modal id="docs-modal-dismiss" title="closeOnOverlay = false" :closeOnOverlay="false">
            <x-slot:icon><x-icon path="sl.linear.info-circle" /></x-slot:icon>
            Try clicking outside this modal on the overlay — it won't close. Set <code>closeOnOverlay="false"</code> to require an explicit close action. Use the close button or press ESC to dismiss.
            <x-slot:footer>
                <x-button block data-modal-close="docs-modal-dismiss">Close</x-button>
            </x-slot:footer>
        </x-modal>
    </div>
<pre class="cd-code"><code>&lt;x-modal id="m-strict" title="Cannot dismiss by backdrop" :closeOnOverlay="false"&gt;
    ...
&lt;/x-modal&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Custom Trigger</h2>
    <div class="cd-example__stage">
        <button type="button" data-modal-open="docs-modal-trigger" style="display:flex;align-items:center;gap:12px;border:1px solid var(--border,#e5e7eb);border-radius:16px;padding:16px;background:var(--surface,#fff);cursor:pointer;text-align:left">
            <span style="display:flex;width:48px;height:48px;flex:0 0 auto;align-items:center;justify-content:center;border-radius:12px;background:var(--accent-soft,#e0e7ff);color:var(--accent,#4f46e5)"><x-icon path="sl.linear.settings" /></span>
            <span style="display:flex;flex-direction:column;gap:2px">
                <span style="font-size:14px;font-weight:600">Settings</span>
                <span style="font-size:12px;color:var(--muted,#6b7280)">Manage your preferences</span>
            </span>
        </button>
        <x-modal id="docs-modal-trigger" title="Settings" iconVariant="accent">
            <x-slot:icon><x-icon path="sl.linear.settings" /></x-slot:icon>
            Any element carrying <code>data-modal-open</code> becomes a trigger — this example shows a card-style trigger with an icon and descriptive text instead of a standard button.
            <x-slot:footer>
                <x-button type="secondary" data-modal-close="docs-modal-trigger">Cancel</x-button>
                <x-button data-modal-close="docs-modal-trigger">Save</x-button>
            </x-slot:footer>
        </x-modal>
    </div>
<pre class="cd-code"><code>&lt;button type="button" data-modal-open="settings" class="my-card-trigger"&gt; ... &lt;/button&gt;
&lt;x-modal id="settings" title="Settings" iconVariant="accent"&gt; ... &lt;/x-modal&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Inline (Custom Portal)</h2>
    <div class="cd-example__stage" style="display:block">
        <p style="margin:0 0 4px;font-size:14px">Render the dialog markup inline where it is declared instead of the global <code>#modals</code> stack.</p>
        <p style="margin:0 0 12px;font-size:12px;color:var(--muted,#6b7280)">Pass <code>inline</code> to keep the dialog inside a custom container / stacking context.</p>
        <x-button data-modal-open="docs-modal-inline">Open Modal</x-button>
        <x-modal id="docs-modal-inline" title="Inline Portal" size="md" inline>
            <x-slot:icon><x-icon path="sl.linear.stars-minimalistic" /></x-slot:icon>
            With <code>inline</code>, the <code>&lt;dialog&gt;</code> is emitted at its declaration site rather than pushed to the shared modal stack — the Blade equivalent of a custom portal container.
            <x-slot:footer>
                <x-button block data-modal-close="docs-modal-inline">Close</x-button>
            </x-slot:footer>
        </x-modal>
    </div>
<pre class="cd-code"><code>&lt;x-modal id="m-inline" title="Inline Portal" inline&gt; ... &lt;/x-modal&gt;
&lt;!-- inline = render in place; boosted = OOB-swap into #modals over htmx --&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>id</code></td><td><code>string</code></td><td><code>default-modal</code></td><td>Unique id; targeted by <code>data-modal-open</code> / <code>data-modal-close</code></td></tr>
            <tr><td><code>title</code></td><td><code>string</code></td><td>—</td><td>Heading rendered in the dialog header</td></tr>
            <tr><td><code>icon</code></td><td><code>slot</code></td><td>—</td><td>Header icon markup (pass via <code>&lt;x-slot:icon&gt;</code>)</td></tr>
            <tr><td><code>iconVariant</code></td><td><code>default | accent | success | warning | danger</code></td><td><code>default</code></td><td>Colour of the icon badge</td></tr>
            <tr><td><code>size</code></td><td><code>xs | sm | md | lg | cover | full</code></td><td><code>md</code></td><td>Maximum width of the dialog</td></tr>
            <tr><td><code>placement</code></td><td><code>auto | top | center | bottom</code></td><td><code>auto</code></td><td>Vertical position in the viewport</td></tr>
            <tr><td><code>backdrop</code></td><td><code>opaque | blur | transparent</code></td><td><code>opaque</code></td><td>How the page behind is obscured</td></tr>
            <tr><td><code>scroll</code></td><td><code>inside | outside</code></td><td><code>inside</code></td><td>Where overflowing content scrolls</td></tr>
            <tr><td><code>closeOnOverlay</code></td><td><code>boolean</code></td><td><code>true</code></td><td>Allow dismissing by clicking the backdrop</td></tr>
            <tr><td><code>footer</code></td><td><code>slot</code></td><td>—</td><td>Action row (pass via <code>&lt;x-slot:footer&gt;</code>)</td></tr>
            <tr><td><code>inline</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Render in place instead of the shared <code>#modals</code> stack</td></tr>
            <tr><td><code>boosted</code></td><td><code>boolean</code></td><td><code>false</code></td><td>OOB-swap the dialog into <code>#modals</code> over an htmx response</td></tr>
            <tr><td><code>loadUrl</code></td><td><code>string</code></td><td>—</td><td>Lazy-load body content from this URL on open</td></tr>
        </tbody>
    </table>
</div>
