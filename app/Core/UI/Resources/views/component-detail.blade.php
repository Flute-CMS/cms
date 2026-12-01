@extends('flute::layouts.app')

@section('title', $title . ' — Components')

@push('styles')
<style>
.cd{max-width:900px;margin:0 auto;padding:40px 24px 96px}
.cd__back{display:inline-flex;align-items:center;gap:6px;font-size:13px;color:var(--text-400);margin-bottom:20px}
.cd__back:hover{color:var(--foreground)}
.cd__eyebrow{font:600 12px/1.2 monospace;letter-spacing:.08em;text-transform:uppercase;color:var(--text-400)}
.cd__head{margin-bottom:8px}
.cd__head h1{margin:6px 0;font-family:Unbounded,serif;font-size:clamp(26px,4vw,40px);font-weight:700}
.cd__lead{color:var(--text-400);font-size:16px;max-width:60ch;margin-bottom:12px}
.cd-example{margin-top:40px}
.cd-example__title{font-size:19px;font-weight:600;margin:0 0 6px;letter-spacing:var(--tracking-snug,-.01em)}
.cd-example__desc{color:var(--text-400);font-size:14px;margin:0 0 14px;max-width:60ch}
.cd-example__stage{display:flex;flex-wrap:wrap;gap:14px;align-items:center;padding:32px;border:1px solid var(--separator);border-radius:14px;background:var(--surface-secondary);min-height:96px;max-width:100%;overflow-x:auto}
.cd-props{margin-top:48px}
.cd-props table{width:100%;border-collapse:collapse;font-size:13px}
.cd-props th,.cd-props td{text-align:left;padding:10px 12px;border-bottom:1px solid var(--separator);vertical-align:top}
.cd-props th{font-weight:600;color:var(--text-400);font-size:11px;letter-spacing:.05em;text-transform:uppercase}
.cd-props code{font-family:monospace;font-size:12px;background:var(--surface-secondary);padding:1px 5px;border-radius:5px}
.cd-code{margin:12px 0 0;padding:16px 18px;background:var(--surface-tertiary,var(--background-900,#111));border:1px solid var(--separator);border-radius:12px;overflow-x:auto;font:12.5px/1.7 ui-monospace,SFMono-Regular,Menlo,monospace;color:var(--text-100,inherit)}
.cd-code code{font:inherit;white-space:pre}
.cd__todo{margin-top:32px;color:var(--text-400)}
.cmp-states{display:flex;flex-direction:column;gap:22px}
.cmp-states__row{display:flex;flex-direction:column;gap:10px;padding:20px;border:1px solid var(--separator);border-radius:12px;background:var(--surface-secondary)}
.cmp-states__label{font:600 11px/1.2 monospace;letter-spacing:.07em;text-transform:uppercase;color:var(--text-400)}
.cmp-states__stage{display:flex;flex-wrap:wrap;gap:14px;align-items:center}
.cmp-states__na{color:var(--text-400)}
@media(max-width:640px){.cd{padding-inline:16px}.cd-example__stage{padding:20px}.cd-props{overflow-x:auto}}
</style>
@endpush

@push('content')
<div class="cd">
    <a class="cd__back" href="/_dev/ui-kit/components"><x-icon path="sl.linear.arrow-left" /> All components</a>
    <div class="cd__eyebrow">{{ ucfirst(str_replace('-', ' ', $category)) }}</div>
    <header class="cd__head"><h1>{{ $title }}</h1></header>

    @if($hasDocs)
        @include('ui::_docs.' . $alias)
    @else
        <p class="cd__todo">Detailed examples for <code>{{ $title }}</code> are being ported 1:1 from the reference docs. Current states:</p>
        <div class="cmp-states" style="margin-top:20px">@include('ui::_showcases.' . $category, ['alias' => $alias, 'mode' => 'states'])</div>
    @endif
</div>
@endpush
