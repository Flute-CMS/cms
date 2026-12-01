@php $flagUrl = \Flute\Core\Localization\LocaleText::flag((string) $locale); @endphp
@if($flagUrl)<img class="flute-flag" src="{{ $flagUrl }}" alt="" width="16" height="16" loading="lazy" decoding="async">@endif
