<section class="email-panel__card" aria-label="{{ __('admin-emails.preview.title') }}">
    <header class="email-panel__head" data-control-size="sm">
        <x-fields.buttongroup name="email_view" size="small" value="html" :options="[
            'html' => ['label' => __('admin-emails.preview.html')],
            'text' => ['label' => __('admin-emails.preview.text')],
        ]" />
        <div class="email-panel__toggles">
            <x-fields.buttongroup name="email_device" size="small" value="desktop" :options="[
                'desktop' => ['icon' => 'sl.linear.monitor', 'tooltip' => __('admin-emails.preview.desktop')],
                'mobile' => ['icon' => 'sl.linear.smartphone', 'tooltip' => __('admin-emails.preview.mobile')],
            ]" />
            <x-fields.buttongroup name="email_theme" size="small" value="light" :options="[
                'light' => ['icon' => 'sl.linear.sun', 'tooltip' => __('admin-emails.preview.light')],
                'dark' => ['icon' => 'sl.linear.moon', 'tooltip' => __('admin-emails.preview.dark')],
            ]" />
        </div>
    </header>
    <dl class="email-panel__meta">
        <div data-email-meta-to hidden><dt>{{ __('admin-emails.preview.to') }}</dt><dd data-email-to></dd></div>
        <div><dt>{{ __('admin-emails.preview.from') }}</dt><dd data-email-from>—</dd></div>
        <div><dt>{{ __('admin-emails.preview.subject') }}</dt><dd data-email-subject>—</dd></div>
    </dl>
    <ul class="email-panel__problems" data-email-problems aria-live="polite" hidden></ul>
    <div class="email-panel__stage" data-email-stage data-device="desktop" aria-busy="true">
        {{-- No allow-scripts and no allow-same-origin: the message renders as an inert, opaque-origin document. --}}
        <iframe
            class="email-panel__frame"
            title="{{ __('admin-emails.preview.frame_title') }}"
            sandbox="allow-popups allow-popups-to-escape-sandbox"
            referrerpolicy="no-referrer"
            data-email-frame
        ></iframe>
        <pre class="email-panel__text" data-email-text hidden></pre>
    </div>
</section>
