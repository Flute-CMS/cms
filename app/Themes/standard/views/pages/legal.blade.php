@extends('flute::layouts.app')

@section('title')
    {{ $title }}
@endsection

@php
    // Index ids stay stable for any heading language and for duplicate headings.
    $toc = [];
    $html = preg_replace_callback('~<h2>(.*?)</h2>~s', static function (array $m) use (&$toc): string {
        $id = 's-' . (count($toc) + 1);
        $toc[] = ['id' => $id, 'label' => trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5))];

        return '<h2 id="' . $id . '"><a class="legal-prose__anchor" href="#' . $id . '">' . $m[1] . '</a></h2>';
    }, $html) ?? $html;
    $legal = app(\Flute\Core\Legal\LegalDocuments::class);
@endphp

@push('content')
    <div class="container">
        <div class="legal-page">
            <nav class="legal-page__docs" aria-label="{{ __('legal.nav_label') }}" hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true">
                @foreach (\Flute\Core\Legal\LegalDocuments::DOCUMENTS as $doc)
                    <a href="{{ $legal->url($doc) }}" @if ($doc === $document) aria-current="page" @endif>{{ __('legal.titles.' . $doc) }}</a>
                @endforeach
            </nav>

            <div class="legal-page__layout">
                <article class="legal-page__main">
                    <h1 class="legal-page__title">{{ $title }}</h1>
                    <div class="legal-prose">
                        {!! $html !!}
                    </div>
                </article>

                @if ($toc !== [])
                    <nav class="legal-page__toc" aria-label="{{ __('legal.toc') }}">
                        <p class="legal-page__toc-title">{{ __('legal.toc') }}</p>
                        <ul>
                            @foreach ($toc as $item)
                                <li><a href="#{{ $item['id'] }}">{{ $item['label'] }}</a></li>
                            @endforeach
                        </ul>
                    </nav>
                    @at(tt('assets/scripts/pages/legal-toc.js'))
                @endif
            </div>
        </div>
    </div>
@endpush
