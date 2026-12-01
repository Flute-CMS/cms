<p class="cd__lead">A menu of actions triggered from a button. Compose the items with <code>&lt;x-menu.item&gt;</code>, group them with <code>&lt;x-menu.section&gt;</code> and add shortcuts with <code>&lt;x-kbd&gt;</code>.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage">
        <x-dropdown id="docs-dd-default" label="Actions">
            <x-menu.item value="new-file">New file</x-menu.item>
            <x-menu.item value="copy-link">Copy link</x-menu.item>
            <x-menu.item value="edit-file">Edit file</x-menu.item>
            <x-menu.item value="delete-file" variant="danger">Delete file</x-menu.item>
        </x-dropdown>
    </div>
<pre class="cd-code"><code>&lt;x-dropdown id="actions" label="Actions"&gt;
    &lt;x-menu.item value="new-file"&gt;New file&lt;/x-menu.item&gt;
    &lt;x-menu.item value="copy-link"&gt;Copy link&lt;/x-menu.item&gt;
    &lt;x-menu.item value="edit-file"&gt;Edit file&lt;/x-menu.item&gt;
    &lt;x-menu.item value="delete-file" variant="danger"&gt;Delete file&lt;/x-menu.item&gt;
&lt;/x-dropdown&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Icons</h2>
    <div class="cd-example__stage">
        <x-dropdown id="docs-dd-icons" label="Actions">
            <x-menu.item value="new-file"><x-icon path="sl.linear.document-add" /> New file <x-kbd variant="light">⌘N</x-kbd></x-menu.item>
            <x-menu.item value="open-file"><x-icon path="sl.linear.folder-open" /> Open file <x-kbd variant="light">⌘O</x-kbd></x-menu.item>
            <x-menu.item value="save-file"><x-icon path="sl.linear.diskette" /> Save file <x-kbd variant="light">⌘S</x-kbd></x-menu.item>
            <x-menu.item value="delete-file" variant="danger"><x-icon path="sl.linear.trash-bin-minimalistic" /> Delete file <x-kbd variant="light">⌘⇧D</x-kbd></x-menu.item>
        </x-dropdown>
    </div>
<pre class="cd-code"><code>&lt;x-dropdown id="actions" label="Actions"&gt;
    &lt;x-menu.item value="new-file"&gt;&lt;x-icon path="sl.linear.document-add" /&gt; New file &lt;x-kbd variant="light"&gt;⌘N&lt;/x-kbd&gt;&lt;/x-menu.item&gt;
    &lt;x-menu.item value="open-file"&gt;&lt;x-icon path="sl.linear.folder-open" /&gt; Open file &lt;x-kbd variant="light"&gt;⌘O&lt;/x-kbd&gt;&lt;/x-menu.item&gt;
    &lt;x-menu.item value="delete-file" variant="danger"&gt;&lt;x-icon path="sl.linear.trash-bin-minimalistic" /&gt; Delete file&lt;/x-menu.item&gt;
&lt;/x-dropdown&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Descriptions</h2>
    <div class="cd-example__stage">
        <x-dropdown id="docs-dd-desc" label="Actions">
            <x-menu.item value="new-file" icon="sl.linear.document-add" description="Create a new file">New file</x-menu.item>
            <x-menu.item value="open-file" icon="sl.linear.folder-open" description="Open an existing file">Open file</x-menu.item>
            <x-menu.item value="save-file" icon="sl.linear.diskette" description="Save the current file">Save file</x-menu.item>
            <x-menu.item value="delete-file" variant="danger" icon="sl.linear.trash-bin-minimalistic" description="Move to trash">Delete file</x-menu.item>
        </x-dropdown>
    </div>
<pre class="cd-code"><code>&lt;x-dropdown id="actions" label="Actions"&gt;
    &lt;x-menu.item value="new-file" description="Create a new file"&gt;
        &lt;x-icon path="sl.linear.document-add" /&gt; New file
    &lt;/x-menu.item&gt;
    &lt;x-menu.item value="delete-file" variant="danger" description="Move to trash"&gt;
        &lt;x-icon path="sl.linear.trash-bin-minimalistic" /&gt; Delete file
    &lt;/x-menu.item&gt;
&lt;/x-dropdown&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Keyboard Shortcuts</h2>
    <div class="cd-example__stage">
        <x-dropdown id="docs-dd-kbd" label="Actions">
            <x-menu.item value="new">New <x-kbd variant="light">⌘N</x-kbd></x-menu.item>
            <x-menu.item value="open">Open <x-kbd variant="light">⌘O</x-kbd></x-menu.item>
            <x-menu.item value="save">Save <x-kbd variant="light">⌘S</x-kbd></x-menu.item>
            <x-menu.item value="delete" variant="danger">Delete <x-kbd variant="light">⌘⇧D</x-kbd></x-menu.item>
        </x-dropdown>
    </div>
<pre class="cd-code"><code>&lt;x-dropdown id="actions" label="Actions"&gt;
    &lt;x-menu.item value="new"&gt;New &lt;x-kbd variant="light"&gt;⌘N&lt;/x-kbd&gt;&lt;/x-menu.item&gt;
    &lt;x-menu.item value="save"&gt;Save &lt;x-kbd variant="light"&gt;⌘S&lt;/x-kbd&gt;&lt;/x-menu.item&gt;
&lt;/x-dropdown&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Sections</h2>
    <div class="cd-example__stage">
        <x-dropdown id="docs-dd-sections" label="Menu">
            <x-menu.section label="Actions">
                <x-menu.item value="new-file"><x-icon path="sl.linear.document-add" /> New file</x-menu.item>
                <x-menu.item value="edit-file"><x-icon path="sl.linear.pen" /> Edit file</x-menu.item>
            </x-menu.section>
            <x-separator />
            <x-menu.section label="Danger zone">
                <x-menu.item value="delete-file" variant="danger"><x-icon path="sl.linear.trash-bin-minimalistic" /> Delete file</x-menu.item>
            </x-menu.section>
        </x-dropdown>
    </div>
<pre class="cd-code"><code>&lt;x-dropdown id="menu" label="Menu"&gt;
    &lt;x-menu.section label="Actions"&gt;
        &lt;x-menu.item value="new-file"&gt;&lt;x-icon path="sl.linear.document-add" /&gt; New file&lt;/x-menu.item&gt;
        &lt;x-menu.item value="edit-file"&gt;&lt;x-icon path="sl.linear.pen" /&gt; Edit file&lt;/x-menu.item&gt;
    &lt;/x-menu.section&gt;
    &lt;x-separator /&gt;
    &lt;x-menu.section label="Danger zone"&gt;
        &lt;x-menu.item value="delete-file" variant="danger"&gt;&lt;x-icon path="sl.linear.trash-bin-minimalistic" /&gt; Delete file&lt;/x-menu.item&gt;
    &lt;/x-menu.section&gt;
&lt;/x-dropdown&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Disabled Items</h2>
    <div class="cd-example__stage">
        <x-dropdown id="docs-dd-disabled" label="Menu">
            <x-menu.section label="Actions">
                <x-menu.item value="new-file"><x-icon path="sl.linear.document-add" /> New file</x-menu.item>
                <x-menu.item value="edit-file"><x-icon path="sl.linear.pen" /> Edit file</x-menu.item>
            </x-menu.section>
            <x-separator />
            <x-menu.section label="Danger zone">
                <x-menu.item value="delete-file" variant="danger" disabled><x-icon path="sl.linear.trash-bin-minimalistic" /> Delete file</x-menu.item>
            </x-menu.section>
        </x-dropdown>
    </div>
<pre class="cd-code"><code>&lt;x-dropdown id="menu" label="Menu"&gt;
    &lt;x-menu.item value="new-file"&gt;New file&lt;/x-menu.item&gt;
    &lt;x-menu.item value="delete-file" variant="danger" disabled&gt;Delete file&lt;/x-menu.item&gt;
&lt;/x-dropdown&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Single Selection</h2>
    <div class="cd-example__stage">
        <x-dropdown id="docs-dd-single" label="Fruit">
            <x-menu.section label="Select a fruit">
                <x-menu.item value="apple" selection-mode="single" selected>Apple</x-menu.item>
                <x-menu.item value="banana" selection-mode="single">Banana</x-menu.item>
                <x-menu.item value="cherry" selection-mode="single">Cherry</x-menu.item>
            </x-menu.section>
            <x-menu.item value="orange" selection-mode="single">Orange</x-menu.item>
            <x-menu.item value="pear" selection-mode="single">Pear</x-menu.item>
        </x-dropdown>
    </div>
<pre class="cd-code"><code>&lt;x-dropdown id="fruit" label="Fruit"&gt;
    &lt;x-menu.item value="apple" selection-mode="single" selected&gt;Apple&lt;/x-menu.item&gt;
    &lt;x-menu.item value="banana" selection-mode="single"&gt;Banana&lt;/x-menu.item&gt;
    &lt;x-menu.item value="cherry" selection-mode="single"&gt;Cherry&lt;/x-menu.item&gt;
&lt;/x-dropdown&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Multiple Selection</h2>
    <div class="cd-example__stage">
        <x-dropdown id="docs-dd-multi" label="Preferred Fruits">
            <x-menu.section label="Select a fruit">
                <x-menu.item value="apple" selection-mode="multiple" selected>Apple</x-menu.item>
                <x-menu.item value="banana" selection-mode="multiple" selected>Banana</x-menu.item>
                <x-menu.item value="cherry" selection-mode="multiple">Cherry</x-menu.item>
            </x-menu.section>
            <x-menu.item value="orange" selection-mode="multiple">Orange</x-menu.item>
            <x-menu.item value="pear" selection-mode="multiple">Pear</x-menu.item>
        </x-dropdown>
    </div>
<pre class="cd-code"><code>&lt;x-dropdown id="fruits" label="Preferred Fruits"&gt;
    &lt;x-menu.item value="apple" selection-mode="multiple" selected&gt;Apple&lt;/x-menu.item&gt;
    &lt;x-menu.item value="banana" selection-mode="multiple" selected&gt;Banana&lt;/x-menu.item&gt;
    &lt;x-menu.item value="cherry" selection-mode="multiple"&gt;Cherry&lt;/x-menu.item&gt;
&lt;/x-dropdown&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Section-Level Selection</h2>
    <div class="cd-example__stage">
        <x-dropdown id="docs-dd-seclevel" label="Styles">
            <x-menu.section label="Actions">
                <x-menu.item value="cut">Cut <x-kbd variant="light">⌘X</x-kbd></x-menu.item>
                <x-menu.item value="copy">Copy <x-kbd variant="light">⌘C</x-kbd></x-menu.item>
                <x-menu.item value="paste">Paste <x-kbd variant="light">⌘U</x-kbd></x-menu.item>
            </x-menu.section>
            <x-separator />
            <x-menu.section label="Text Style">
                <x-menu.item value="bold" selection-mode="multiple" selected>Bold <x-kbd variant="light">⌘B</x-kbd></x-menu.item>
                <x-menu.item value="italic" selection-mode="multiple" selected>Italic <x-kbd variant="light">⌘I</x-kbd></x-menu.item>
                <x-menu.item value="underline" selection-mode="multiple">Underline <x-kbd variant="light">⌘U</x-kbd></x-menu.item>
            </x-menu.section>
            <x-separator />
            <x-menu.section label="Text Alignment">
                <x-menu.item value="left" selection-mode="single" indicator="dot" selected>Left <x-kbd variant="light">⌥A</x-kbd></x-menu.item>
                <x-menu.item value="center" selection-mode="single" indicator="dot">Center <x-kbd variant="light">⌥H</x-kbd></x-menu.item>
                <x-menu.item value="right" selection-mode="single" indicator="dot">Right <x-kbd variant="light">⌥D</x-kbd></x-menu.item>
            </x-menu.section>
        </x-dropdown>
    </div>
<pre class="cd-code"><code>&lt;x-menu.section label="Text Alignment"&gt;
    &lt;x-menu.item value="left" selection-mode="single" indicator="dot" selected&gt;Left&lt;/x-menu.item&gt;
    &lt;x-menu.item value="center" selection-mode="single" indicator="dot"&gt;Center&lt;/x-menu.item&gt;
&lt;/x-menu.section&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Submenus</h2>
    <div class="cd-example__stage">
        <x-dropdown id="docs-dd-submenu" label="Share">
            <x-menu.item value="copy-link">Copy Link</x-menu.item>
            <x-menu.item value="facebook">Facebook</x-menu.item>
            <x-menu.item value="twitter">X / Twitter</x-menu.item>
            <x-menu.item value="other" submenu title="More options">
                <x-menu.item value="email">Email</x-menu.item>
                <x-menu.item value="sms">Messages</x-menu.item>
                <x-menu.item value="airdrop">AirDrop</x-menu.item>
            </x-menu.item>
        </x-dropdown>
    </div>
<pre class="cd-code"><code>&lt;x-dropdown id="share" label="Share"&gt;
    &lt;x-menu.item value="copy-link"&gt;Copy Link&lt;/x-menu.item&gt;
    &lt;x-menu.item value="facebook"&gt;Facebook&lt;/x-menu.item&gt;
    &lt;x-menu.item value="other" submenu&gt;Other&lt;/x-menu.item&gt;
&lt;/x-dropdown&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Placement</h2>
    <div class="cd-example__stage">
        <x-dropdown id="docs-dd-place-top" label="Top" placement="top-start">
            <x-menu.item value="new-file">New file</x-menu.item>
            <x-menu.item value="open-file">Open file</x-menu.item>
        </x-dropdown>
        <x-dropdown id="docs-dd-place-end" label="Bottom end" placement="bottom-end">
            <x-menu.item value="new-file">New file</x-menu.item>
            <x-menu.item value="open-file">Open file</x-menu.item>
        </x-dropdown>
    </div>
<pre class="cd-code"><code>&lt;x-dropdown id="menu" label="Top" placement="top-start"&gt;…&lt;/x-dropdown&gt;
&lt;x-dropdown id="menu" label="Bottom end" placement="bottom-end"&gt;…&lt;/x-dropdown&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <p style="margin:0 0 12px;opacity:.75"><code>&lt;x-dropdown&gt;</code></p>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>id</code></td><td><code>string</code></td><td><code>dropdown</code></td><td>Unique id linking the trigger to its popover</td></tr>
            <tr><td><code>label</code></td><td><code>string</code></td><td><code>id</code></td><td>Text shown on the trigger button</td></tr>
            <tr><td><code>placement</code></td><td><code>bottom-start | bottom-end | top-start | top-end</code></td><td><code>bottom-start</code></td><td>Where the popover opens relative to the trigger</td></tr>
        </tbody>
    </table>
    <p style="margin:16px 0 12px;opacity:.75"><code>&lt;x-menu.item&gt;</code></p>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>value</code></td><td><code>string</code></td><td><code>''</code></td><td>Item key reported on selection</td></tr>
            <tr><td><code>variant</code></td><td><code>default | danger</code></td><td><code>default</code></td><td>Visual style of the item</td></tr>
            <tr><td><code>description</code></td><td><code>string</code></td><td>—</td><td>Secondary text under the label</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the item is disabled</td></tr>
            <tr><td><code>selected</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the item is selected</td></tr>
            <tr><td><code>selectionMode</code></td><td><code>single | multiple</code></td><td>—</td><td>Enables the selection indicator</td></tr>
            <tr><td><code>indicator</code></td><td><code>checkmark | dot</code></td><td><code>checkmark</code></td><td>Selection indicator style</td></tr>
            <tr><td><code>submenu</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Renders a submenu chevron</td></tr>
        </tbody>
    </table>
</div>
