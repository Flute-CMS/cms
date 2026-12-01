<span class="flute-language-progress" data-language-row="{{ $row['id'] }}" data-done="{{ $row['done'] }}" data-total="{{ $row['total'] }}">
    <progress max="{{ max(1, $row['total']) }}" value="{{ $row['done'] }}" aria-label="{{ __('admin-translations.languages.progress') }}: {{ $row['name'] }}"></progress>
    <b data-language-percent>{{ $row['percent'] }}%</b>
    <span data-language-count>{{ __('admin-translations.languages.count', [':done' => number_format($row['done'], 0, '', ' '), ':total' => number_format($row['total'], 0, '', ' ')]) }}</span>
</span>
