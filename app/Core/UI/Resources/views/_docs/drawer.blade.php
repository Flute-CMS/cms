<p class="cd__lead">A panel that slides in from an edge of the screen, built on the native <code>&lt;dialog&gt;</code> element.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage">
        <x-button type="secondary" data-modal-open="docs-drawer-basic">Open Drawer</x-button>
        <x-drawer id="docs-drawer-basic" title="Drawer Title">
            <p>This is a drawer built on the native dialog element. It slides in from the right edge of the screen with a smooth CSS transition.</p>
            <x-slot:footer>
                <x-button type="secondary" data-modal-close="docs-drawer-basic">Cancel</x-button>
                <x-button data-modal-close="docs-drawer-basic">Confirm</x-button>
            </x-slot:footer>
        </x-drawer>
    </div>
<pre class="cd-code"><code>&lt;x-button type="secondary" data-modal-open="my-drawer"&gt;Open Drawer&lt;/x-button&gt;
&lt;x-drawer id="my-drawer" title="Drawer Title"&gt;
    &lt;p&gt;This is a drawer built on the native dialog element.&lt;/p&gt;
    &lt;x-slot:footer&gt;
        &lt;x-button type="secondary" data-modal-close="my-drawer"&gt;Cancel&lt;/x-button&gt;
        &lt;x-button data-modal-close="my-drawer"&gt;Confirm&lt;/x-button&gt;
    &lt;/x-slot:footer&gt;
&lt;/x-drawer&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Placements</h2>
    <div class="cd-example__stage">
        <x-button type="secondary" data-modal-open="docs-drawer-bottom">Bottom</x-button>
        <x-button type="secondary" data-modal-open="docs-drawer-top">Top</x-button>
        <x-button type="secondary" data-modal-open="docs-drawer-left">Left</x-button>
        <x-button type="secondary" data-modal-open="docs-drawer-right">Right</x-button>
        @foreach(['bottom' => 'Bottom', 'top' => 'Top', 'left' => 'Left', 'right' => 'Right'] as $p => $label)
            <x-drawer :id="'docs-drawer-'.$p" :placement="$p" :title="$label.' Drawer'">
                <p>This drawer slides in from the <strong>{{ $p }}</strong> edge of the screen.</p>
                <x-slot:footer>
                    <x-button type="secondary" :data-modal-close="'docs-drawer-'.$p">Cancel</x-button>
                    <x-button :data-modal-close="'docs-drawer-'.$p">Done</x-button>
                </x-slot:footer>
            </x-drawer>
        @endforeach
    </div>
<pre class="cd-code"><code>&lt;x-drawer id="d-left" placement="left" title="Left Drawer"&gt;…&lt;/x-drawer&gt;
&lt;x-drawer id="d-right" placement="right" title="Right Drawer"&gt;…&lt;/x-drawer&gt;
&lt;x-drawer id="d-top" placement="top" title="Top Drawer"&gt;…&lt;/x-drawer&gt;
&lt;x-drawer id="d-bottom" placement="bottom" title="Bottom Drawer"&gt;…&lt;/x-drawer&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Backdrop Variants</h2>
    <div class="cd-example__stage">
        <x-button type="secondary" data-modal-open="docs-drawer-bd-opaque">Opaque</x-button>
        <x-button type="secondary" data-modal-open="docs-drawer-bd-blur">Blur</x-button>
        <x-button type="secondary" data-modal-open="docs-drawer-bd-transparent">Transparent</x-button>
        @foreach(['opaque' => 'Opaque', 'blur' => 'Blur', 'transparent' => 'Transparent'] as $b => $label)
            <x-drawer :id="'docs-drawer-bd-'.$b" :backdrop="$b" :title="'Backdrop: '.$label">
                <p>This drawer uses the <code>{{ $b }}</code> backdrop variant.</p>
                <x-slot:footer>
                    <x-button block :data-modal-close="'docs-drawer-bd-'.$b">Close</x-button>
                </x-slot:footer>
            </x-drawer>
        @endforeach
    </div>
<pre class="cd-code"><code>&lt;x-drawer id="d1" backdrop="opaque" title="Backdrop"&gt;…&lt;/x-drawer&gt;
&lt;x-drawer id="d2" backdrop="blur" title="Backdrop"&gt;…&lt;/x-drawer&gt;
&lt;x-drawer id="d3" backdrop="transparent" title="Backdrop"&gt;…&lt;/x-drawer&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Navigation</h2>
    <div class="cd-example__stage">
        <x-button type="secondary" data-modal-open="docs-drawer-nav"><x-icon path="sl.linear.list" /> Menu</x-button>
        <x-drawer id="docs-drawer-nav" placement="left" title="Navigation">
            <nav style="display:flex;flex-direction:column;gap:4px">
                @foreach(['sl.linear.home' => 'Home', 'sl.linear.magnifer' => 'Search', 'sl.linear.bell' => 'Notifications', 'sl.linear.letter' => 'Messages', 'sl.linear.user' => 'Profile', 'sl.linear.settings' => 'Settings'] as $icon => $label)
                    <x-button type="ghost" style="justify-content:flex-start"><x-icon path="{{ $icon }}" /> {{ $label }}</x-button>
                @endforeach
            </nav>
        </x-drawer>
    </div>
<pre class="cd-code"><code>&lt;x-button data-modal-open="nav"&gt;&lt;x-icon path="sl.linear.list" /&gt; Menu&lt;/x-button&gt;
&lt;x-drawer id="nav" placement="left" title="Navigation"&gt;
    &lt;nav&gt;
        &lt;x-button type="ghost"&gt;&lt;x-icon path="sl.linear.home" /&gt; Home&lt;/x-button&gt;
        &lt;x-button type="ghost"&gt;&lt;x-icon path="sl.linear.settings" /&gt; Settings&lt;/x-button&gt;
    &lt;/nav&gt;
&lt;/x-drawer&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Non-Dismissable</h2>
    <div class="cd-example__stage">
        <x-button type="secondary" data-modal-open="docs-drawer-nd">Important Action</x-button>
        <x-drawer id="docs-drawer-nd" :closeOnOverlay="false" title="Confirm Action">
            <p>This drawer cannot be dismissed by clicking outside. You must use one of the buttons below.</p>
            <x-slot:footer>
                <x-button type="secondary" data-modal-close="docs-drawer-nd">Cancel</x-button>
                <x-button data-modal-close="docs-drawer-nd">Confirm</x-button>
            </x-slot:footer>
        </x-drawer>
    </div>
<pre class="cd-code"><code>&lt;x-drawer id="d" :closeOnOverlay="false" title="Confirm Action"&gt;
    &lt;p&gt;This drawer cannot be dismissed by clicking outside.&lt;/p&gt;
    &lt;x-slot:footer&gt;
        &lt;x-button data-modal-close="d"&gt;Confirm&lt;/x-button&gt;
    &lt;/x-slot:footer&gt;
&lt;/x-drawer&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Scrollable Content</h2>
    <div class="cd-example__stage">
        <x-button type="secondary" data-modal-open="docs-drawer-scroll">Terms & Conditions</x-button>
        <x-drawer id="docs-drawer-scroll" title="Terms & Conditions">
            @for($i = 1; $i <= 20; $i++)
                <p style="margin-bottom:12px">Paragraph {{ $i }}: Lorem ipsum dolor sit amet, consectetur adipiscing elit. Nullam pulvinar risus non risus hendrerit venenatis. Pellentesque sit amet hendrerit risus, sed porttitor quam.</p>
            @endfor
            <x-slot:footer>
                <x-button type="secondary" data-modal-close="docs-drawer-scroll">Decline</x-button>
                <x-button data-modal-close="docs-drawer-scroll">Accept</x-button>
            </x-slot:footer>
        </x-drawer>
    </div>
<pre class="cd-code"><code>&lt;x-drawer id="d" title="Terms &amp; Conditions"&gt;
    &lt;p&gt;Paragraph 1…&lt;/p&gt;
    &lt;x-slot:footer&gt;
        &lt;x-button type="secondary" data-modal-close="d"&gt;Decline&lt;/x-button&gt;
        &lt;x-button data-modal-close="d"&gt;Accept&lt;/x-button&gt;
    &lt;/x-slot:footer&gt;
&lt;/x-drawer&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Form</h2>
    <div class="cd-example__stage">
        <x-button type="secondary" data-modal-open="docs-drawer-form">Edit Profile</x-button>
        <x-drawer id="docs-drawer-form" title="Edit Profile">
            <form style="display:flex;flex-direction:column;gap:16px">
                <x-textfield name="name" label="Name" placeholder="Enter your name" fullWidth />
                <x-textfield name="email" type="email" label="Email" placeholder="Enter your email" fullWidth />
                <x-textfield name="bio" label="Bio" placeholder="Tell us about yourself" fullWidth />
            </form>
            <x-slot:footer>
                <x-button type="secondary" data-modal-close="docs-drawer-form">Cancel</x-button>
                <x-button data-modal-close="docs-drawer-form">Save Changes</x-button>
            </x-slot:footer>
        </x-drawer>
    </div>
<pre class="cd-code"><code>&lt;x-drawer id="d" title="Edit Profile"&gt;
    &lt;form&gt;
        &lt;x-textfield name="name" label="Name" placeholder="Enter your name" fullWidth /&gt;
        &lt;x-textfield name="email" type="email" label="Email" fullWidth /&gt;
    &lt;/form&gt;
    &lt;x-slot:footer&gt;
        &lt;x-button data-modal-close="d"&gt;Save Changes&lt;/x-button&gt;
    &lt;/x-slot:footer&gt;
&lt;/x-drawer&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>id</code></td><td><code>string</code></td><td><code>drawer</code></td><td>Unique id; opened by <code>data-modal-open</code>, closed by <code>data-modal-close</code></td></tr>
            <tr><td><code>placement</code></td><td><code>left | right | top | bottom</code></td><td><code>right</code></td><td>Edge the drawer slides in from</td></tr>
            <tr><td><code>title</code></td><td><code>string</code></td><td>—</td><td>Heading rendered in the drawer header</td></tr>
            <tr><td><code>footer</code></td><td><code>slot</code></td><td>—</td><td>Footer content, provided via <code>&lt;x-slot:footer&gt;</code></td></tr>
            <tr><td><code>backdrop</code></td><td><code>opaque | blur | transparent</code></td><td><code>opaque</code></td><td>Backdrop appearance behind the drawer</td></tr>
            <tr><td><code>handle</code></td><td><code>boolean</code></td><td>auto</td><td>Show the drag handle (defaults on for top/bottom)</td></tr>
            <tr><td><code>closeOnOverlay</code></td><td><code>boolean</code></td><td><code>true</code></td><td>Whether clicking the backdrop closes the drawer</td></tr>
        </tbody>
    </table>
</div>
