@extends('flute::layouts.app')

@php
    $_fsSeo = is_array($meta['seo'] ?? null) ? $meta['seo'] : [];
    $_fsSeoTitle = trim((string) ($_fsSeo['title'] ?? ''));
    $_fsTitle = $_fsSeoTitle ?: trim((string) ($meta['title'] ?? ''));
    $_fsDescription = trim((string) ($_fsSeo['description'] ?? ''));
    $_fsImage = trim((string) ($_fsSeo['image'] ?? ''));
@endphp

@if ($_fsTitle !== '')
    @section('title', $_fsTitle)
@endif

{{-- A hand-written SEO title goes out as is, without the site-name template. --}}
@if ($_fsSeoTitle !== '')
    @section('seo_title', $_fsSeoTitle)
@endif

@if ($_fsDescription !== '')
    @section('description', $_fsDescription)
@endif

@if (!empty($_fsSeo['noindex']))
    @section('robots', 'noindex, nofollow')
@endif

@if ($_fsImage !== '')
    @section('og_image', asset($_fsImage))
    @section('twitter_image', asset($_fsImage))
@endif

@push('content')
    <div data-fs-canvas data-fs-page="{{ $pageId }}" @if (($revision ?? null) !== null) data-fs-revision="{{ $revision }}" @endif>{!! $sectionsHtml !!}</div>
@endpush
