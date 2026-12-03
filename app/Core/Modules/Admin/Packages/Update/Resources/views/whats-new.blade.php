@php
    /**
     * Pending engine release notes; the sidebar update card links to #whats-new.
     *
     * @var array<string, mixed>|null $cms
     */
    use Flute\Admin\Packages\Update\Pages\UpdateNotesPage;

    $changelog = (string) ($cms['changelog'] ?? '');
@endphp
@if($cms !== null)
    <section class="up-card up-notes" id="whats-new" aria-labelledby="whats-new-title">
        <header class="up-card__head">
            <h3 class="up-card__title" id="whats-new-title">{{ __('admin-update.whats_new', ['version' => $cms['available']]) }}</h3>
            @if(!empty($cms['release_date']))
                <span class="up-card__meta">{{ $cms['release_date'] }}</span>
            @endif
        </header>

        @if($changelog !== '')
            <div class="up-notes__prose md-content">{!! $changelog !!}</div>
            <a class="up-card__more" href="{{ UpdateNotesPage::url('cms') }}">{{ __('admin-update.notes.full') }}</a>
        @else
            <p class="up-card__empty">{{ __('admin-update.no_changelog') }}</p>
        @endif
    </section>
@endif
