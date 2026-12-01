@php $img = 'https://picsum.photos/seed'; @endphp
<p class="cd__lead">A flexible container that groups related content, media and actions.</p>

<section class="cd-example">
    <h2 class="cd-example__title">Usage</h2>
    <div class="cd-example__stage">
        <x-card style="width:400px;max-width:100%">
            <x-slot:header>
                <x-icon path="sl.linear.dollar-minimalistic" style="color:var(--primary);font-size:24px" />
                <h5 class="card__title">Become an Acme Creator!</h5>
                <p class="card__description">Visit the Acme Creator Hub to sign up today and start earning credits from your fans and followers.</p>
            </x-slot:header>
            <x-slot:footer><x-link href="https://example.com" external>Creator Hub</x-link></x-slot:footer>
        </x-card>
    </div>
<pre class="cd-code"><code>&lt;x-card style="width:400px"&gt;
    &lt;x-slot:header&gt;
        &lt;x-icon path="sl.linear.dollar-minimalistic" /&gt;
        &lt;h5 class="card__title"&gt;Become an Acme Creator!&lt;/h5&gt;
        &lt;p class="card__description"&gt;Visit the Acme Creator Hub…&lt;/p&gt;
    &lt;/x-slot:header&gt;
    &lt;x-slot:footer&gt;&lt;x-link href="https://example.com" external&gt;Creator Hub&lt;/x-link&gt;&lt;/x-slot:footer&gt;
&lt;/x-card&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Anatomy</h2>
    <div class="cd-example__stage">
        <x-card title="Card Title" subtitle="Card description goes here" footer-text="Footer content" style="width:320px;max-width:100%">
            <p>Body content lives in the default slot.</p>
        </x-card>
    </div>
<pre class="cd-code"><code>&lt;x-card title="Card Title" subtitle="Card description goes here" footer-text="Footer content"&gt;
    &lt;p&gt;Body content lives in the default slot.&lt;/p&gt;
&lt;/x-card&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Variants</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:16px;width:320px;max-width:100%">
            <x-card variant="transparent" title="Transparent" subtitle="Minimal prominence with transparent background">
                <p>Use for less important content or nested cards</p>
            </x-card>
            <x-card variant="default" title="Default" subtitle="Standard card appearance">
                <p>The default card variant for most use cases</p>
            </x-card>
            <x-card variant="secondary" title="Secondary" subtitle="Medium prominence">
                <p>Use to draw moderate attention</p>
            </x-card>
            <x-card variant="tertiary" title="Tertiary" subtitle="Higher prominence">
                <p>Use for primary or featured content</p>
            </x-card>
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-card variant="transparent" title="Transparent" subtitle="…" /&gt;
&lt;x-card variant="default" title="Default" subtitle="…" /&gt;
&lt;x-card variant="secondary" title="Secondary" subtitle="…" /&gt;
&lt;x-card variant="tertiary" title="Tertiary" subtitle="…" /&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">Horizontal Layout</h2>
    <div class="cd-example__stage" style="display:block">
        <x-card style="width:100%">
            <div style="display:flex;flex-direction:column;gap:16px;align-items:stretch">
                <div style="display:flex;gap:16px;flex-wrap:wrap">
                    <div style="height:120px;width:120px;flex-shrink:0;border-radius:16px;overflow:hidden">
                        <img src="{{ $img }}/cherries/400/400" alt="Cherries" loading="lazy" style="width:100%;height:100%;object-fit:cover;transform:scale(1.25)">
                    </div>
                    <div style="flex:1;min-width:220px">
                        <h5 class="card__title">Become an ACME Creator!</h5>
                        <p class="card__description">Lorem ipsum dolor sit amet consectetur. Sed arcu donec id aliquam dolor sed amet faucibus etiam.</p>
                    </div>
                </div>
                <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
                    <div style="display:flex;flex-direction:column">
                        <span style="font-size:14px;font-weight:500">Only 10 spots</span>
                        <span style="font-size:12px;color:var(--muted)">Submission ends Oct 10.</span>
                    </div>
                    <x-button>Apply Now</x-button>
                </div>
            </div>
        </x-card>
    </div>
<pre class="cd-code"><code>&lt;x-card&gt;
    &lt;div style="display:flex;gap:16px"&gt;
        &lt;img src="…/cherries.jpeg" style="width:120px;height:120px;border-radius:16px"&gt;
        &lt;div&gt;&lt;h5 class="card__title"&gt;Become an ACME Creator!&lt;/h5&gt;…&lt;/div&gt;
    &lt;/div&gt;
    &lt;div style="display:flex;justify-content:space-between"&gt;…&lt;x-button&gt;Apply Now&lt;/x-button&gt;&lt;/div&gt;
&lt;/x-card&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Avatar</h2>
    <div class="cd-example__stage">
        @foreach ([['Indie Hackers','148 members','demo1','IH','By Martha'],['AI Builders','362 members','demo2','AB','By John']] as [$t,$m,$im,$fb,$by])
        <x-card style="width:200px">
            <x-slot:header>
                <img src="{{ $img }}/{{ $im }}/112/112" alt="{{ $t }}" loading="lazy" style="width:56px;height:56px;border-radius:16px;object-fit:cover">
                <h5 class="card__title" style="margin-top:8px">{{ $t }}</h5>
                <p class="card__description">{{ $m }}</p>
            </x-slot:header>
            <x-slot:footer>
                <div style="display:flex;gap:8px;align-items:center">
                    <x-avatar size="sm" fallback="{{ $fb }}" style="width:20px;height:20px" />
                    <span style="font-size:12px">{{ $by }}</span>
                </div>
            </x-slot:footer>
        </x-card>
        @endforeach
    </div>
<pre class="cd-code"><code>&lt;x-card style="width:200px"&gt;
    &lt;x-slot:header&gt;
        &lt;img src="…/demo1.jpg" style="width:56px;border-radius:16px"&gt;
        &lt;h5 class="card__title"&gt;Indie Hackers&lt;/h5&gt;
        &lt;p class="card__description"&gt;148 members&lt;/p&gt;
    &lt;/x-slot:header&gt;
    &lt;x-slot:footer&gt;&lt;x-avatar size="sm" fallback="IH" /&gt; By Martha&lt;/x-slot:footer&gt;
&lt;/x-card&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Form</h2>
    <div class="cd-example__stage">
        <x-card style="width:100%;max-width:28rem">
            <x-slot:header>
                <h5 class="card__title">Login</h5>
                <p class="card__description">Enter your credentials to access your account</p>
            </x-slot:header>
            <form style="display:flex;flex-direction:column;gap:16px">
                <div style="display:flex;flex-direction:column;gap:6px">
                    <x-label>Email</x-label>
                    <x-input type="email" name="email" placeholder="email@example.com" />
                </div>
                <div style="display:flex;flex-direction:column;gap:6px">
                    <x-label>Password</x-label>
                    <x-input type="password" name="password" placeholder="••••••••" />
                </div>
            </form>
            <x-slot:footer>
                <div style="display:flex;flex-direction:column;gap:8px">
                    <x-button block submit>Sign In</x-button>
                    <x-link href="#" style="text-align:center;font-size:14px">Forgot password?</x-link>
                </div>
            </x-slot:footer>
        </x-card>
    </div>
<pre class="cd-code"><code>&lt;x-card style="max-width:28rem"&gt;
    &lt;x-slot:header&gt;&lt;h5 class="card__title"&gt;Login&lt;/h5&gt;…&lt;/x-slot:header&gt;
    &lt;form&gt;
        &lt;x-label&gt;Email&lt;/x-label&gt;&lt;x-input type="email" name="email" /&gt;
        &lt;x-label&gt;Password&lt;/x-label&gt;&lt;x-input type="password" name="password" /&gt;
    &lt;/form&gt;
    &lt;x-slot:footer&gt;&lt;x-button block submit&gt;Sign In&lt;/x-button&gt;…&lt;/x-slot:footer&gt;
&lt;/x-card&gt;</code></pre>
</section>

<section class="cd-example">
    <h2 class="cd-example__title">With Images</h2>
    <div class="cd-example__stage" style="display:block">
        <div style="display:flex;flex-direction:column;gap:16px;width:100%;max-width:42rem;margin:0 auto">
            <x-card>
                <x-slot:header>
                    <div style="display:flex;gap:12px;align-items:flex-start">
                        <x-icon path="sl.linear.dollar-minimalistic" style="color:var(--primary);font-size:28px;flex-shrink:0" />
                        <div style="display:flex;flex-direction:column;gap:2px">
                            <span style="font-size:12px;font-weight:500;text-transform:uppercase;color:var(--muted)">Payment</span>
                            <h5 class="card__title">You can now withdraw on crypto</h5>
                            <p class="card__description">Add your wallet in settings to withdraw</p>
                        </div>
                    </div>
                </x-slot:header>
                <x-slot:footer><x-link href="#" external>Go to settings</x-link></x-slot:footer>
            </x-card>

            <x-card style="min-height:200px;overflow:hidden;position:relative;border-radius:24px">
                <img src="{{ $img }}/neo2/800/600" alt="NEO Home Robot" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover">
                <div style="position:relative;z-index:1;display:flex;flex-direction:column;height:100%;min-height:168px">
                    <div>
                        <div style="font-size:12px;font-weight:600;letter-spacing:.05em;color:rgba(0,0,0,.7)">NEO</div>
                        <div style="font-size:14px;font-weight:500;color:rgba(0,0,0,.5)">Home Robot</div>
                    </div>
                    <div style="margin-top:auto;display:flex;align-items:center;justify-content:space-between">
                        <div><div style="font-size:14px;font-weight:500;color:#000">Available soon</div><div style="font-size:12px;color:rgba(0,0,0,.6)">Get notified</div></div>
                        <x-button size="sm" type="tertiary" style="background:#fff;color:#000">Notify me</x-button>
                    </div>
                </div>
            </x-card>

            @foreach ([['Bridging the Future','Today, 6:30 PM','robot1'],['Avocado Hackathon','Wed, 4:30 PM','avocado'],['Sound Electro | Beyond art','Fri, 8:00 PM','oranges']] as [$t,$when,$im])
            <x-card variant="transparent" style="padding:4px">
                <div style="display:flex;gap:12px;align-items:center">
                    <img src="{{ $img }}/{{ $im }}/144/144" alt="{{ $t }}" loading="lazy" style="width:72px;height:72px;flex-shrink:0;border-radius:12px;object-fit:cover">
                    <div style="display:flex;flex-direction:column;gap:2px">
                        <h5 class="card__title" style="font-size:14px">{{ $t }}</h5>
                        <p class="card__description" style="font-size:12px">{{ $when }}</p>
                    </div>
                </div>
            </x-card>
            @endforeach
        </div>
    </div>
<pre class="cd-code"><code>&lt;x-card style="position:relative;overflow:hidden"&gt;
    &lt;img src="…/neo2.jpeg" style="position:absolute;inset:0;object-fit:cover"&gt;
    &lt;div style="position:relative;z-index:1"&gt;…&lt;x-button size="sm" type="tertiary"&gt;Notify me&lt;/x-button&gt;&lt;/div&gt;
&lt;/x-card&gt;

&lt;x-card variant="transparent"&gt;
    &lt;div style="display:flex;gap:12px"&gt;
        &lt;img src="…/robot1.jpeg" style="width:72px;border-radius:12px"&gt;
        &lt;div&gt;&lt;h5 class="card__title"&gt;Bridging the Future&lt;/h5&gt;&lt;p class="card__description"&gt;Today, 6:30 PM&lt;/p&gt;&lt;/div&gt;
    &lt;/div&gt;
&lt;/x-card&gt;</code></pre>
</section>

<div class="cd-props">
    <h2 class="cd-example__title">API Reference</h2>
    <table>
        <thead><tr><th>Prop</th><th>Type</th><th>Default</th><th>Description</th></tr></thead>
        <tbody>
            <tr><td><code>variant</code></td><td><code>default | secondary | tertiary | transparent</code></td><td><code>default</code></td><td>Surface prominence of the card</td></tr>
            <tr><td><code>title</code></td><td><code>string</code></td><td>—</td><td>Header title (ignored when a <code>header</code> slot is provided)</td></tr>
            <tr><td><code>subtitle</code></td><td><code>string</code></td><td>—</td><td>Header description under the title</td></tr>
            <tr><td><code>footerText</code></td><td><code>string</code></td><td>—</td><td>Simple footer text (ignored when a <code>footer</code> slot is provided)</td></tr>
            <tr><td><code>withoutPadding</code></td><td><code>boolean</code></td><td><code>false</code></td><td>Remove the card's outer padding</td></tr>
            <tr><td><code>headerClass</code></td><td><code>string</code></td><td><code>''</code></td><td>Extra classes on the header wrapper</td></tr>
            <tr><td><code>bodyClass</code></td><td><code>string</code></td><td><code>''</code></td><td>Extra classes on the content wrapper</td></tr>
            <tr><td><code>footerClass</code></td><td><code>string</code></td><td><code>''</code></td><td>Extra classes on the footer wrapper</td></tr>
            <tr><td><code>header</code> (slot)</td><td><code>slot</code></td><td>—</td><td>Custom header markup</td></tr>
            <tr><td><code>footer</code> (slot)</td><td><code>slot</code></td><td>—</td><td>Custom footer markup</td></tr>
        </tbody>
    </table>
</div>
