@props(['documents' => [], 'name' => \Flute\Core\Legal\Consents::FIELD, 'id' => 'legal-consent'])
@php
    $legal = app(\Flute\Core\Legal\LegalDocuments::class);
    $links = [];
    foreach ((array) $documents as $document) {
        if (\Flute\Core\Legal\LegalDocuments::exists((string) $document)) {
            $links[] = '<a href="' . e($legal->url($document)) . '" target="_blank" rel="noopener">' . e($legal->title($document)) . '</a>';
        }
    }
@endphp
@if ($links !== [])
    <div {{ $attributes->merge(['class' => 'legal-consent']) }}>
        <x-fields.checkbox :name="$name" :id="$id" required>{!! __('legal.consent.agree', [':documents' => implode(', ', $links)]) !!}</x-fields.checkbox>
    </div>
@endif
