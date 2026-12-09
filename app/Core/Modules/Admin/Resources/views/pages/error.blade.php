@php
    /**
     * Admin HTTP errors (404/403/…). Product Shell only — never admin::app.
     */
    $code = (int) ($code ?? 404);
    $message = (string) ($message ?? __('def.page_not_found'));
    $title = $code . ' - ' . $message;
    $isFragment = false;
    try {
        $isFragment = function_exists('request')
            && request()
            && method_exists(request(), 'htmx')
            && request()->htmx()->isHtmxRequest();
    } catch (\Throwable) {
        $isFragment = false;
    }
@endphp
@if ($isFragment)
    <div id="screen-container" class="flute-ui-page" hx-encoding="multipart/form-data">
        <span hidden data-shell-title="{{ \Flute\Core\Seo\SeoHead::title((string) $title, (string) config('app.name'), (string) config('app.title_template', ':title — :site')) }}"></span>
        @include('admin::pages.partials.error-body', ['code' => $code, 'message' => $message])
        <div id="modals-container"></div>
    </div>
@else
    @php
        $schemaHtml = view('admin::pages.partials.error-body', [
            'code' => $code,
            'message' => $message,
        ])->render();
    @endphp
    @include('admin::ui.shell-chrome', [
        'schemaHtml' => $schemaHtml,
        'title' => $title,
    ])
@endif
