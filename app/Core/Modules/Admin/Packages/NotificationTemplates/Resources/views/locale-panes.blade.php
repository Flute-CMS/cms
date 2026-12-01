{{-- One part of the e-mail (subject, body, …) in every language; the form's language switcher shows one pane (admin-i18n.js). --}}
<div class="email-i18n" data-i18n-field data-field="{{ $field }}">
    @foreach($panes as $locale => $html)
        <div class="email-i18n__pane" data-i18n-pane="{{ $locale }}" @if($locale !== $default) hidden @endif>{!! $html !!}</div>
    @endforeach
</div>
