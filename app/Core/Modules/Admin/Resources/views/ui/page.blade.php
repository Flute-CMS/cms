@php
    /** @var string $schemaHtml */
    /** @var string|null $title */
@endphp
<div id="screen-container" class="flute-ui-page" hx-encoding="multipart/form-data">
    @if (!empty($title))
        @php
            // Record name first, so the tab reads the record before the page.
            $docTitle = ( ( $crumbRecord ?? null ) ? $crumbRecord . ' · ' : '' ) . __((string) $title);
        @endphp
        @section('title', $docTitle)
        <span hidden data-shell-title="{{ \Flute\Core\Seo\SeoHead::title($docTitle, (string) config('app.name'), (string) config('app.title_template', ':title — :site')) }}"></span>
    @endif
    <template data-shell-crumbs-next>@include('admin-ui::shell.partials.crumbs', [
        'crumbs' => \Flute\Admin\UI\Shell\ShellCrumbs::trail(
            \Flute\Admin\UI\Shell\ProductShell::navigationTree(static fn (string $cap): bool => user()->can($cap)),
            '/' . ltrim((string) request()->getPathInfo(), '/'),
            $crumbRecord ?? null,
            isset($title) ? (string) $title : null,
            $crumbParent ?? null,
        ),
    ])</template>

    {!! $schemaHtml ?? '' !!}

    @php
        try {
            $pageOnboarding = app(\Flute\Admin\UI\Onboarding\ShellOnboarding::class)->build(
                '/' . ltrim((string) request()->getPathInfo(), '/'),
                static fn (string $cap): bool => user()->can($cap),
                user()->getCurrentUser(),
            );
        } catch (\Throwable) {
            $pageOnboarding = ['announce' => null, 'setup' => null, 'update' => null];
        }
    @endphp
    @if ($pageOnboarding['announce'])
        @include('admin-ui::shell.partials.announce', ['announce' => $pageOnboarding['announce']])
    @endif
    <template data-setup-dock-next>@include('admin-ui::shell.partials.setup-dock', ['setup' => $pageOnboarding['setup'], 'update' => $pageOnboarding['update']])</template>

    <div id="modals-container">
        @stack('modals-container')
    </div>
</div>
