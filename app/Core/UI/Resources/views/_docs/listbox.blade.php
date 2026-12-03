<p class="cd__lead">A list of options with single or multiple selection, sections, and disabled items.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage">
        <x-listbox label="Users" style="width:220px">
            <x-listbox.item value="1" description="bob@acme.com" selected><x-avatar size="sm" fallback="B" variant="accent" /> Bob</x-listbox.item>
            <x-listbox.item value="2" description="fred@acme.com"><x-avatar size="sm" fallback="F" variant="success" /> Fred</x-listbox.item>
            <x-listbox.item value="3" description="martha@acme.com"><x-avatar size="sm" fallback="M" variant="warning" /> Martha</x-listbox.item>
        </x-listbox>
    </div>
<pre class="cd-code"><code>&lt;x-listbox label="Users"&gt;
    &lt;x-listbox.item value="1" description="bob@acme.com" selected&gt;
        &lt;x-avatar size="sm" fallback="B" variant="accent" /&gt; Bob
    &lt;/x-listbox.item&gt;
    &lt;x-listbox.item value="2" description="fred@acme.com"&gt;
        &lt;x-avatar size="sm" fallback="F" variant="success" /&gt; Fred
    &lt;/x-listbox.item&gt;
&lt;/x-listbox&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Sections</h2>
    <div class="cd-example__stage">
        <x-surface style="width:256px;border-radius:24px">
            <x-listbox label="File actions" style="width:100%;padding:8px">
                <x-listbox.section label="Actions">
                    <x-listbox.item value="new-file" description="Create a new file"><x-icon path="sl.linear.document-add" /> New file <x-kbd variant="light" style="margin-inline-start:auto">⌘N</x-kbd></x-listbox.item>
                    <x-listbox.item value="edit-file" description="Make changes"><x-icon path="sl.linear.pen" /> Edit file <x-kbd variant="light" style="margin-inline-start:auto">⌘E</x-kbd></x-listbox.item>
                </x-listbox.section>
                <x-separator />
                <x-listbox.section label="Danger zone">
                    <x-listbox.item value="delete-file" variant="danger" description="Move to trash"><x-icon path="sl.linear.trash-bin-minimalistic" /> Delete file <x-kbd variant="light" style="margin-inline-start:auto">⌘⇧D</x-kbd></x-listbox.item>
                </x-listbox.section>
            </x-listbox>
        </x-surface>
    </div>
<pre class="cd-code"><code>&lt;x-listbox label="File actions"&gt;
    &lt;x-listbox.section label="Actions"&gt;
        &lt;x-listbox.item value="new-file" description="Create a new file"&gt;
            &lt;x-icon path="sl.linear.document-add" /&gt; New file
            &lt;x-kbd variant="light"&gt;⌘N&lt;/x-kbd&gt;
        &lt;/x-listbox.item&gt;
    &lt;/x-listbox.section&gt;
    &lt;x-separator /&gt;
    &lt;x-listbox.section label="Danger zone"&gt;
        &lt;x-listbox.item value="delete-file" variant="danger" description="Move to trash"&gt;
            &lt;x-icon path="sl.linear.trash-bin-minimalistic" /&gt; Delete file
        &lt;/x-listbox.item&gt;
    &lt;/x-listbox.section&gt;
&lt;/x-listbox&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Disabled Items</h2>
    <div class="cd-example__stage">
        <x-surface style="width:256px;border-radius:24px">
            <x-listbox label="File actions" style="width:100%;padding:8px">
                <x-listbox.section label="Actions">
                    <x-listbox.item value="new-file" description="Create a new file"><x-icon path="sl.linear.document-add" /> New file <x-kbd variant="light" style="margin-inline-start:auto">⌘N</x-kbd></x-listbox.item>
                    <x-listbox.item value="edit-file" description="Make changes"><x-icon path="sl.linear.pen" /> Edit file <x-kbd variant="light" style="margin-inline-start:auto">⌘E</x-kbd></x-listbox.item>
                </x-listbox.section>
                <x-separator />
                <x-listbox.section label="Danger zone">
                    <x-listbox.item value="delete-file" variant="danger" disabled description="Move to trash"><x-icon path="sl.linear.trash-bin-minimalistic" /> Delete file <x-kbd variant="light" style="margin-inline-start:auto">⌘⇧D</x-kbd></x-listbox.item>
                </x-listbox.section>
            </x-listbox>
        </x-surface>
    </div>
<pre class="cd-code"><code>&lt;x-listbox.item value="delete-file" variant="danger" disabled description="Move to trash"&gt;
    &lt;x-icon path="sl.linear.trash-bin-minimalistic" /&gt; Delete file
&lt;/x-listbox.item&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Multiple Selection</h2>
    <div class="cd-example__stage">
        <x-surface style="width:256px;border-radius:24px">
            <x-listbox label="Users">
                <x-listbox.item value="1" description="bob@acme.com" selected><x-avatar size="sm" fallback="B" variant="accent" /> Bob</x-listbox.item>
                <x-listbox.item value="2" description="fred@acme.com" selected><x-avatar size="sm" fallback="F" variant="success" /> Fred</x-listbox.item>
                <x-listbox.item value="3" description="martha@acme.com"><x-avatar size="sm" fallback="M" variant="warning" /> Martha</x-listbox.item>
            </x-listbox>
        </x-surface>
    </div>
<pre class="cd-code"><code>&lt;x-listbox label="Users"&gt;
    &lt;x-listbox.item value="1" description="bob@acme.com" selected&gt;
        &lt;x-avatar size="sm" fallback="B" variant="accent" /&gt; Bob
    &lt;/x-listbox.item&gt;
    &lt;x-listbox.item value="2" description="fred@acme.com" selected&gt;
        &lt;x-avatar size="sm" fallback="F" variant="success" /&gt; Fred
    &lt;/x-listbox.item&gt;
&lt;/x-listbox&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Controlled</h2>
    <div class="cd-example__stage" style="display:block">
        <x-surface style="width:256px;border-radius:24px">
            <x-listbox label="Users">
                <x-listbox.item value="1" description="bob@acme.com" selected><x-avatar size="sm" fallback="B" variant="accent" /> Bob</x-listbox.item>
                <x-listbox.item value="2" description="fred@acme.com"><x-avatar size="sm" fallback="F" variant="success" /> Fred</x-listbox.item>
                <x-listbox.item value="3" description="martha@acme.com"><x-avatar size="sm" fallback="M" variant="warning" /> Martha</x-listbox.item>
            </x-listbox>
        </x-surface>
        <p style="margin-top:12px;font-size:14px;color:var(--muted-foreground,#888)">Selected: Bob</p>
    </div>
<pre class="cd-code"><code>&lt;x-listbox.item value="1" description="bob@acme.com" selected&gt;
    &lt;x-avatar size="sm" fallback="B" variant="accent" /&gt; Bob
&lt;/x-listbox.item&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Scrollbar / Long List</h2>
    <div class="cd-example__stage">
        <x-surface style="width:260px;border-radius:24px;overflow:hidden">
            <div style="height:208px;overflow-y:auto;padding:4px">
                <x-listbox label="Animals">
                    @foreach(['Aardvark','Alpaca','Antelope','Bear','Cat','Dog','Fox','Giraffe','Kangaroo','Koala','Lemur','Otter','Panda','Penguin','Rabbit','Snake','Turtle','Wombat','Zebra'] as $animal)
                        <x-listbox.item :value="strtolower($animal)">{{ $animal }}</x-listbox.item>
                    @endforeach
                </x-listbox>
            </div>
        </x-surface>
    </div>
<pre class="cd-code"><code>&lt;div style="height:208px;overflow-y:auto"&gt;
    &lt;x-listbox label="Animals"&gt;
        &lt;x-listbox.item value="aardvark"&gt;Aardvark&lt;/x-listbox.item&gt;
        &lt;x-listbox.item value="alpaca"&gt;Alpaca&lt;/x-listbox.item&gt;
    &lt;/x-listbox&gt;
&lt;/div&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Large List</h2>
    <div class="cd-example__stage">
        <x-surface style="width:300px;border-radius:24px;overflow:hidden">
            <div style="height:320px;overflow-y:auto;padding:4px">
                <x-listbox label="Users">
                    @foreach(['Emma Smith','Liam Johnson','Olivia Williams','Noah Brown','Ava Jones','James Garcia','Sophia Miller','Oliver Davis','Isabella Rodriguez','Lucas Martinez','Mia Anderson','Ethan Taylor'] as $i => $name)
                        <x-listbox.item :value="$i" description="{{ str_replace(' ', '.', strtolower($name)) }}@acme.com">{{ $name }}</x-listbox.item>
                    @endforeach
                </x-listbox>
            </div>
        </x-surface>
    </div>
<pre class="cd-code"><code>&lt;x-listbox label="Users"&gt;
    &lt;x-listbox.item value="1" description="emma.smith@acme.com"&gt;Emma Smith&lt;/x-listbox.item&gt;
&lt;/x-listbox&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <h3 style="margin:16px 0 8px;font-size:14px;font-weight:600">&lt;x-listbox&gt;</h3>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>label</code></td><td><code>string</code></td><td>—</td><td>Accessible label (aria-label) for the list</td></tr>
        </tbody>
    </table>
    <h3 style="margin:16px 0 8px;font-size:14px;font-weight:600">&lt;x-listbox.item&gt;</h3>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>value</code></td><td><code>string</code></td><td><code>''</code></td><td>Key emitted for this option</td></tr>
            <tr><td><code>description</code></td><td><code>string</code></td><td>—</td><td>Secondary text below the label</td></tr>
            <tr><td><code>selected</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the item is selected (shows indicator)</td></tr>
            <tr><td><code>disabled</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Whether the item is disabled</td></tr>
            <tr><td><code>variant</code></td><td><code>default | danger</code></td><td><code>default</code></td><td>Visual style of the item</td></tr>
        </tbody>
    </table>
    <h3 style="margin:16px 0 8px;font-size:14px;font-weight:600">&lt;x-listbox.section&gt;</h3>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>label</code></td><td><code>string</code></td><td>—</td><td>Section heading text</td></tr>
        </tbody>
    </table>
</div>
