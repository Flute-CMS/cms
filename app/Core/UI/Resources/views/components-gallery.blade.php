@extends('flute::layouts.app')

@section('title', 'All Components')

@push('styles')
<style>
.cmp-gallery{max-width:1240px;margin:0 auto;padding:48px 24px 96px}
.cmp-gallery__head{margin-bottom:16px}
.cmp-gallery__eyebrow{font:600 12px/1.2 monospace;letter-spacing:.08em;text-transform:uppercase;color:var(--text-400)}
.cmp-gallery__head h1{margin:6px 0 8px;font-family:Unbounded,serif;font-size:clamp(28px,4vw,44px);font-weight:700}
.cmp-gallery__head p{color:var(--text-400);max-width:640px}
.cmp-gallery__section{margin-top:52px}
.cmp-gallery__section > h2{font-family:Unbounded,serif;font-size:22px;font-weight:700;margin:0 0 20px}
.cmp-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:24px}
.cmp-card{position:relative;display:flex;flex-direction:column;gap:14px}
.cmp-card__preview{position:relative;display:flex;align-items:center;justify-content:center;min-height:220px;max-height:220px;padding:28px;border:1px solid var(--separator);border-radius:16px;background:var(--surface-secondary);overflow:hidden;transition:border-color var(--duration-fast,.15s) var(--ease-out,ease),transform var(--duration-fast,.15s) var(--ease-out,ease)}
{{-- Preview is static: live children must not take click/focus — overlay button owns both. --}}
.cmp-card__preview,.cmp-card__preview *{pointer-events:none}
.cmp-card__preview > *{max-width:100%}
.cmp-card__title{font-size:18px;font-weight:600;letter-spacing:var(--tracking-snug,-.01em)}
.cmp-card__open{position:absolute;inset:0;bottom:38px;width:100%;padding:0;border:none;background:none;cursor:pointer;border-radius:16px}
.cmp-card:hover .cmp-card__preview{border-color:var(--border-secondary);transform:translateY(-2px)}
.cmp-card__open:focus-visible{outline:2px solid var(--focus,var(--accent));outline-offset:2px}
.cmp-states{display:flex;flex-direction:column;gap:22px}
.cmp-states__row{display:flex;flex-direction:column;gap:10px;padding-bottom:22px;border-bottom:1px solid var(--separator)}
.cmp-states__row:last-child{border-bottom:none;padding-bottom:0}
.cmp-states__label{font:600 11px/1.2 monospace;letter-spacing:.07em;text-transform:uppercase;color:var(--text-400)}
.cmp-states__stage{display:flex;flex-wrap:wrap;gap:14px;align-items:center}
.cmp-states__na{color:var(--text-400)}
@media(max-width:960px){.cmp-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:640px){.cmp-grid{grid-template-columns:1fr}.cmp-gallery{padding-inline:16px}}
</style>
@endpush

@push('content')
<div class="cmp-gallery">
    <header class="cmp-gallery__head">
        <div class="cmp-gallery__eyebrow">Development only / Component library</div>
        <h1>All Components</h1>
        <p>Explore the full component library. Click any component to see all of its variants and states.</p>
    </header>

    @foreach($groups as $category => $group)
        @php([$label, $entries] = $group)
        <section class="cmp-gallery__section">
            <h2>{{ $label }}</h2>
            <div class="cmp-grid">
                @foreach($entries as $entry)
                    @php([$alias, $title] = $entry)
                    <div class="cmp-card">
                        <div class="cmp-card__preview">@include('ui::_showcases.' . $category, ['alias' => $alias, 'mode' => 'preview'])</div>
                        <div class="cmp-card__title">{{ $title }}</div>
                        <a class="cmp-card__open" href="/_dev/ui-kit/c/{{ $alias }}" aria-label="{{ $title }} — open"></a>
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach
</div>
@endpush
